<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UtilisateurResource;
use App\Models\Utilisateur;
use Illuminate\Http\Request;

class MoiController extends Controller
{
    public function show(Request $request): UtilisateurResource
    {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $request->user();

        return new UtilisateurResource($utilisateur);
    }
}
