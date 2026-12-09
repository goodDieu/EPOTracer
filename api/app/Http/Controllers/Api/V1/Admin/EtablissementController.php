<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ActionAudit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EtablissementRequest;
use App\Http\Resources\Admin\EtablissementResource;
use App\Models\Etablissement;
use App\Models\Utilisateur;
use App\Services\JournalAuditService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EtablissementController extends Controller
{
    public function __construct(private readonly JournalAuditService $journal) {}

    /** Informations publiques (nom, logo) affichées dès la page de connexion. */
    public function show(): EtablissementResource
    {
        return new EtablissementResource(Etablissement::courant());
    }

    public function update(EtablissementRequest $request): EtablissementResource
    {
        $etablissement = Etablissement::courant();
        Gate::authorize('update', $etablissement);

        $avant = $etablissement->only(array_keys($request->validated()));
        $etablissement->fill($request->validated())->save();
        $this->journal->modification(ActionAudit::ModificationEtablissement, $this->acteur($request), $etablissement, $avant);

        return new EtablissementResource($etablissement);
    }

    public function televerserLogo(Request $request): EtablissementResource
    {
        $etablissement = Etablissement::courant();
        Gate::authorize('update', $etablissement);
        $request->validate([
            'logo' => ['required', 'file', 'mimetypes:image/png,image/jpeg,image/webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
        ], ['logo.mimetypes' => 'Le logo doit être une image PNG, JPEG ou WebP.', 'logo.max' => 'Le logo ne doit pas dépasser 2 Mo.']);

        $fichier = $request->file('logo');
        abort_unless($fichier instanceof UploadedFile, 422);
        $chemin = $fichier->storeAs('etablissement', Str::random(32).'.'.$fichier->guessExtension(), 'local');

        $ancien = $etablissement->logo_chemin;
        $etablissement->forceFill(['logo_chemin' => $chemin])->save();
        if ($ancien !== null) {
            Storage::disk('local')->delete($ancien);
        }

        $this->journal->enregistrer(ActionAudit::ModificationEtablissement, $this->acteur($request), $etablissement,
            apres: ['logo' => 'nouveau logo']);

        return new EtablissementResource($etablissement);
    }

    public function logo(): StreamedResponse
    {
        $chemin = Etablissement::courant()->logo_chemin;
        abort_if($chemin === null || ! Storage::disk('local')->exists($chemin), 404);

        return Storage::disk('local')->response($chemin, null, [
            'Cache-Control' => 'public, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    private function acteur(Request $request): Utilisateur
    {
        /** @var Utilisateur */
        return $request->user();
    }
}
