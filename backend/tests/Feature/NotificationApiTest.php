<?php

namespace Tests\Feature;

use App\Models\NotificationLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class NotificationApiTest extends TestCase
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

    private function notify(User $user, string $type): NotificationLog
    {
        return NotificationLog::create([
            'user_id' => $user->id,
            'payment_id' => null,
            'type' => $type,
            'channel' => 'in_app',
            'payload' => ['note' => 'interne'],
            'status' => 'queued',
        ]);
    }

    public function test_un_client_ne_voit_que_ses_notifications(): void
    {
        $client = $this->makeUser('client', 'notif.a@example.com');
        $autre = $this->makeUser('client', 'notif.b@example.com');
        $this->notify($client, 'payment.paid');
        $this->notify($client, 'payment.failed');
        $this->notify($autre, 'payment.paid');

        $this->withToken($this->login($client))
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('unread_count', 2)
            ->assertJsonPath('data.0.type', 'payment.failed')
            ->assertJsonPath('data.0.title', 'Paiement échoué')
            ->assertJsonMissingPath('data.0.payload');
    }

    public function test_marquer_une_notification_comme_lue(): void
    {
        $client = $this->makeUser('client', 'notif.lue@example.com');
        $notification = $this->notify($client, 'payment.paid');
        $token = $this->login($client);

        $this->withToken($token)
            ->postJson("/api/v1/me/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->withToken($token)
            ->getJson('/api/v1/me/notifications?unread=1')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('unread_count', 0);
    }

    public function test_on_ne_peut_pas_lire_la_notification_d_un_autre(): void
    {
        $client = $this->makeUser('client', 'notif.c@example.com');
        $autre = $this->makeUser('client', 'notif.d@example.com');
        $notification = $this->notify($autre, 'payment.paid');

        $this->withToken($this->login($client))
            ->postJson("/api/v1/me/notifications/{$notification->id}/read")
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_tout_marquer_comme_lu(): void
    {
        $client = $this->makeUser('client', 'notif.e@example.com');
        $this->notify($client, 'payment.paid');
        $this->notify($client, 'refund.completed');

        $this->withToken($this->login($client))
            ->postJson('/api/v1/me/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.marked', 2);
    }

    // Les fournisseurs ont accès à leurs propres notifications, jamais à celles des clients.
    public function test_un_fournisseur_ne_voit_pas_les_notifications_des_clients(): void
    {
        $client = $this->makeUser('client', 'notif.g@example.com');
        $fournisseur = $this->makeUser('supplier', 'notif.f@example.com');
        $this->notify($client, 'payment.paid');
        $this->notify($fournisseur, 'settlement.confirmed');

        $this->withToken($this->login($fournisseur))
            ->getJson('/api/v1/me/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'settlement.confirmed');
    }

    public function test_un_responsable_financier_n_a_pas_acces_aux_notifications(): void
    {
        $finance = $this->makeUser('finance', 'notif.fin@example.com');

        $this->withToken($this->login($finance))
            ->getJson('/api/v1/me/notifications')
            ->assertForbidden();
    }
}
