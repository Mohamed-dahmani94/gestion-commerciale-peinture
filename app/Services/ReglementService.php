<?php

namespace App\Services;

use App\Exceptions\RegleMetier;
use App\Models\Client;
use App\Models\Reglement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReglementService
{
    public function __construct(private Numerotation $num) {}

    /**
     * Encaissement (espèces, chèque, virement). Idempotent sur uuid (saisie hors-ligne).
     * $data = [ uuid?, client_id, date?, mode, montant, cheque_numero?, cheque_banque?, cheque_echeance?, notes?, saisie_hors_ligne? ]
     */
    public function encaisser(array $data, User $user): Reglement
    {
        if (! empty($data['uuid']) && ($r = Reglement::where('uuid', $data['uuid'])->first())) {
            return $r;
        }
        if ((float) $data['montant'] <= 0) {
            throw new RegleMetier('Le montant doit être positif.');
        }
        if ($data['mode'] === 'cheque' && empty($data['cheque_numero'])) {
            throw new RegleMetier('Indiquez le numéro du chèque.');
        }
        Client::findOrFail($data['client_id']);

        return DB::transaction(function () use ($data, $user) {
            $r = Reglement::create([
                'uuid' => $data['uuid'] ?? (string) Str::uuid(),
                'numero' => $this->num->document('RG'),
                'client_id' => $data['client_id'],
                'date' => Carbon::parse($data['date'] ?? now())->toDateString(),
                'mode' => $data['mode'],
                'montant' => round((float) $data['montant'], 2),
                'cheque_numero' => $data['cheque_numero'] ?? null,
                'cheque_banque' => $data['cheque_banque'] ?? null,
                'cheque_echeance' => $data['cheque_echeance'] ?? null,
                'notes' => $data['notes'] ?? null,
                'saisie_hors_ligne' => (bool) ($data['saisie_hors_ligne'] ?? false),
                'user_id' => $user->id,
            ]);
            Journal::log('reglement.encaisse', $r, ['montant' => $r->montant], $user->id);

            return $r;
        });
    }
}
