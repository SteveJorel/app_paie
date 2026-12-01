<?php

namespace Tests\Feature;

use App\Models\Allocation;
use App\Models\CommissionRule;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Payments\SettlementIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class NotificationEventsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email): User
    {
        $user = new User();
        $user->forceFill([
            'name' => 'Test '.$role,
            'email' => $email,
            'password' => Hash::make('MotDePasse123'),
            'role' => $role,
            'status' => 'active',
        ])->save();

        return $user;
    }

    private function login(User $user): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'login' => $user->email,
            'password' => 'MotDePasse123',
        ])->assertOk()->json('token');
    }

    /**
     * Fournisseur actif avec compte propriétaire, paiement et reversement en attente.
     *
     * @return array{0: \App\Models\Settlement, 1: User, 2: Payment}
     */
    private function pendingSettlement(string $paymentStatus = 'paid'): array
    {
        $supplier = Supplier::factory()->create(['status' => 'active']);
        $owner = $this->makeUser('supplier', 'fournisseur@example.com');
        $supplier->update(['owner_user_id' => $owner->id]);

        $order = Order::factory()->create([
            'supplier_id' => $supplier->id,
            'amount_minor' => 10000,
            'currency' => $supplier->settlement_currency,
        ]);

        $payment = Payment::create([
            'reference' => 'PAY-T'.$order->id,
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'provider' => 'sandbox',
            'provider_reference' => 'sbx_ref'.$order->id,
            'amount_minor' => 10000,
            'currency' => $order->currency,
            'payment_method' => 'mobile_money',
            'status' => $paymentStatus,
            'idempotency_key' => 'cle-'.$order->id,
            'confirmed_at' => now(),
        ]);

        Allocation::create([
            'payment_id' => $payment->id,
            'beneficiary_type' => 'supplier',
            'beneficiary_id' => $supplier->id,
            'gross_amount_minor' => 10000,
            'fees_minor' => 0,
            'net_amount_minor' => 9500,
            'currency' => $payment->currency,
            'status' => 'pending',
        ]);

        $settlement = SettlementIssuer::issueFor($payment);

        return [$settlement, $owner, $payment];
    }

    public function test_un_paiement_initie_notifie_le_client(): void
    {
        CommissionRule::factory()->create(['percentage_bps' => 500]);
        $supplier = Supplier::factory()->create(['status' => 'active']);
        $client = $this->makeUser('client', 'client@example.com');
        $order = Order::factory()->create([
            'supplier_id' => $supplier->id,
            'user_id' => $client->id,
            'amount_minor' => 10000,
            'currency' => $supplier->settlement_currency,
        ]);

        $created = $this->withToken($this->login($client))
            ->withHeaders(['Idempotency-Key' => 'cle-notif-0001'])
            ->postJson("/api/v1/orders/{$order->id}/payment-intent", ['payment_method' => 'mobile_money'])
            ->assertCreated();

        $this->assertDatabaseHas('notification_logs', [
            'user_id' => $client->id,
            'payment_id' => $created->json('data.id'),
            'type' => 'payment.created',
        ]);
    }

    public function test_le_responsable_financier_confirme_un_reversement(): void
    {
        [$settlement, $owner, $payment] = $this->pendingSettlement();
        $finance = $this->makeUser('finance', 'finance@example.com');

        $this->withToken($this->login($finance))
            ->postJson("/api/v1/admin/settlements/{$settlement->id}/confirm")
            ->assertOk()
            ->assertJsonPath('data.status', 'settled');

        $this->assertDatabaseHas('settlements', ['id' => $settlement->id, 'status' => 'settled']);
        $this->assertNotNull($settlement->fresh()->settled_at);
        $this->assertDatabaseHas('allocations', ['id' => $settlement->allocation_id, 'status' => 'settled']);
        $this->assertDatabaseHas('ledger_entries', [
            'entry_type' => 'settlement_paid',
            'payment_id' => $payment->id,
            'amount_minor' => 9500,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settlement.confirmed',
            'auditable_id' => $settlement->id,
        ]);
        $this->assertDatabaseHas('notification_logs', [
            'user_id' => $owner->id,
            'payment_id' => null,
            'type' => 'settlement.confirmed',
        ]);
    }

    // Un seul jeton dans ce test (comme SupplierPortalTest) : la notification est créée directement,
    // la confirmation par le responsable financier est couverte par le test précédent.
    public function test_le_fournisseur_voit_la_notification_de_reversement(): void
    {
        [$settlement, $owner] = $this->pendingSettlement();

        NotificationDispatcher::dispatch($owner->id, null, 'settlement.confirmed', [
            'settlement_reference' => $settlement->reference,
        ]);

        $this->withToken($this->login($owner))
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Reversement confirmé')
            ->assertJsonPath('unread_count', 1);
    }

    public function test_un_reversement_ne_peut_pas_etre_confirme_deux_fois(): void
    {
        [$settlement] = $this->pendingSettlement();
        $token = $this->login($this->makeUser('finance', 'finance@example.com'));

        $this->withToken($token)->postJson("/api/v1/admin/settlements/{$settlement->id}/confirm")->assertOk();
        $this->withToken($token)->postJson("/api/v1/admin/settlements/{$settlement->id}/confirm")->assertStatus(409);

        $this->assertDatabaseCount('ledger_entries', 1);
    }

    public function test_un_paiement_rembourse_ne_donne_pas_lieu_a_un_reversement(): void
    {
        [$settlement] = $this->pendingSettlement('refunded');
        $token = $this->login($this->makeUser('finance', 'finance@example.com'));

        $this->withToken($token)
            ->postJson("/api/v1/admin/settlements/{$settlement->id}/confirm")
            ->assertStatus(422);

        $this->assertDatabaseHas('settlements', ['id' => $settlement->id, 'status' => 'pending']);
    }

    public function test_un_fournisseur_ne_peut_pas_confirmer_un_reversement(): void
    {
        [$settlement, $owner] = $this->pendingSettlement();

        $this->withToken($this->login($owner))
            ->postJson("/api/v1/admin/settlements/{$settlement->id}/confirm")
            ->assertForbidden();

        $this->assertDatabaseHas('settlements', ['id' => $settlement->id, 'status' => 'pending']);
    }

    public function test_un_client_ne_peut_pas_confirmer_un_reversement(): void
    {
        [$settlement] = $this->pendingSettlement();
        $client = $this->makeUser('client', 'client@example.com');

        $this->withToken($this->login($client))
            ->postJson("/api/v1/admin/settlements/{$settlement->id}/confirm")
            ->assertForbidden();

        $this->assertDatabaseHas('settlements', ['id' => $settlement->id, 'status' => 'pending']);
    }
}
