<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ActionAudit;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\JournalAuditResource;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use App\Services\Tableur;
use App\Support\LibellesAudit;
use App\Support\Listes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JournalAuditController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', JournalAudit::class);

        return JournalAuditResource::collection($this->requete($request)->paginate(Listes::parPage($request)));
    }

    /** Actions et types d'objets présents, pour alimenter les filtres. */
    public function filtres(): JsonResponse
    {
        Gate::authorize('viewAny', JournalAudit::class);

        return response()->json(['data' => [
            'actions' => collect(ActionAudit::cases())->map(fn (ActionAudit $a): array => ['code' => $a->value, 'libelle' => $a->libelle()])->values(),
            'objets' => JournalAudit::query()->whereNotNull('sujet_type')->distinct()->orderBy('sujet_type')->pluck('sujet_type'),
        ]]);
    }

    public function exporter(Request $request, JournalAuditService $journal): StreamedResponse
    {
        Gate::authorize('viewAny', JournalAudit::class);
        $format = $request->query('format') === 'xlsx' ? 'xlsx' : 'csv';
        $requete = $this->requete($request);

        /** @var Utilisateur $acteur */
        $acteur = $request->user();
        $journal->enregistrer(ActionAudit::ExportJournal, $acteur, apres: ['format' => $format, 'lignes' => (clone $requete)->count()]);

        $lignes = (function () use ($requete): \Generator {
            foreach ($requete->lazyById(500, 'journal_audit.id') as $entree) {
                /** @var JournalAudit $entree */
                yield [
                    $entree->created_at->timezone('Africa/Ouagadougou')->format('d/m/Y H:i:s'),
                    JournalAuditResource::acteur($entree),
                    $entree->action->libelle(),
                    JournalAuditResource::phrase($entree),
                    collect(LibellesAudit::differences($entree->avant, $entree->apres))
                        ->map(fn (array $d): string => $d['champ'].' : '.($d['avant'] ?? LibellesAudit::VIDE).' → '.($d['apres'] ?? LibellesAudit::VIDE))
                        ->implode(' ; '),
                    $entree->ip,
                    LibellesAudit::navigateur($entree->user_agent),
                ];
            }
        })();

        return Tableur::telecharger($format, 'journal-audit-'.now()->format('Y-m-d'),
            ['Date', 'Qui', 'Action', 'Description', 'Détail', 'Adresse IP', 'Navigateur'], $lignes);
    }

    /**
     * @return Builder<JournalAudit>
     */
    private function requete(Request $request): Builder
    {
        $request->validate([
            'action' => ['nullable', Rule::enum(ActionAudit::class)],
            'utilisateur_id' => ['nullable', 'uuid'],
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date'],
        ]);

        $requete = JournalAudit::query();
        if ($request->filled('action')) {
            $requete->where('action', $request->query('action'));
        }
        if ($request->filled('utilisateur_id')) {
            $id = $request->query('utilisateur_id');
            $requete->where(fn (Builder $q) => $q->where('utilisateur_id', $id)->orWhere('sujet_id', $id));
        }
        if ($request->filled('objet')) {
            $requete->where('sujet_type', $request->query('objet'));
        }
        if ($request->filled('du')) {
            $requete->where('created_at', '>=', $request->date('du')?->startOfDay());
        }
        if ($request->filled('au')) {
            $requete->where('created_at', '<=', $request->date('au')?->endOfDay());
        }
        if ($request->filled('q')) {
            $requete->whereAny(['acteur_libelle', 'sujet_libelle', 'ip'], 'ilike', Listes::motif((string) $request->query('q')));
        }

        return $requete->orderByDesc('created_at')->orderByDesc('id');
    }
}
