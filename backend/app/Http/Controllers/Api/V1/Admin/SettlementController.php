<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Allocation;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Settlement;
use App\Models\Supplier;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SettlementController extends Controller
{
    // Liste des reversements, du plus récent au plus ancien, filtrable par statut (pending|settled).
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,settled'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = DB::table('settlements')
            ->join('suppliers', 'suppliers.id', '=', 'settlements.supplier_id')
            ->select([
                'settlements.id',
                'settlements.reference',
                'settlements.status',
                'settlements.currency',
                'settlements.amount_minor',
                'settlements.settled_at',
                'settlements.created_at',
                'suppliers.business_name as supplier_name',
            ])
            ->orderByDesc('settlements.id');

        if (! empty($filters['status'])) {
            $query->where('settlements.status', $filters['status']);
        }

        return response()->json($query->paginate((int) ($filters['per_page'] ?? 20)));
    }

    // Confirme qu'un reversement a bien été effectué auprès du fournisseur.
    public function confirm(Request $request, Settlement $settlement)
    {
        // Lecture sans verrou pour retrouver le paiement : on verrouille ensuite dans le même ordre
        // que le traitement des webhooks (paiement, puis allocation, puis reversement).
        $paymentId = Allocation::whereKey($settlement->allocation_id)->value('payment_id');
        abort_if($paymentId === null, 404);

        return DB::transaction(function () use ($request, $settlement, $paymentId) {
            $payment = Payment::whereKey($paymentId)->lockForUpdate()->firstOrFail();
            $allocation = Allocation::whereKey($settlement->allocation_id)->lockForUpdate()->firstOrFail();
            $locked = Settlement::whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            abort_if($locked->status === 'settled', 409, 'Ce reversement est déjà confirmé.');

            // Un paiement remboursé ou contesté ne doit pas donner lieu à un reversement.
            abort_unless(
                $payment->status === 'paid',
                422,
                "Le paiement associé n'est plus au statut confirmé : le reversement ne peut pas être effectué."
            );

            $locked->update(['status' => 'settled', 'settled_at' => now()]);
            $allocation->update(['status' => 'settled']);

            LedgerEntry::create([
                'entry_type' => 'settlement_paid',
                'payment_id' => $payment->id,
                'beneficiary_type' => 'supplier',
                'beneficiary_id' => $locked->supplier_id,
                'amount_minor' => $locked->amount_minor,
                'currency' => $locked->currency,
            ]);

            AuditLogger::record(
                actorId: $request->user()->id,
                actorRole: $request->user()->role,
                action: 'settlement.confirmed',
                auditableType: Settlement::class,
                auditableId: $locked->id,
                changes: [
                    'reference' => $locked->reference,
                    'amount_minor' => $locked->amount_minor,
                    'currency' => $locked->currency,
                ],
            );

            // Notification au propriétaire du fournisseur, sans lien vers le paiement du client.
            $ownerId = Supplier::whereKey($locked->supplier_id)->value('owner_user_id');

            if ($ownerId !== null) {
                NotificationDispatcher::dispatch((int) $ownerId, null, 'settlement.confirmed', [
                    'settlement_reference' => $locked->reference,
                    'amount_minor' => $locked->amount_minor,
                    'currency' => $locked->currency,
                ]);
            }

            return response()->json(['data' => $locked->fresh()]);
        });
    }
}
