<?php

namespace Tests\Feature;

use App\Models\Export;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Production : les fichiers vont sur le stockage S3 (Supabase), jamais sur le disque du serveur. */
class FichiersS3Test extends TestCase
{
    public function test_logo_et_exports_passent_par_le_disque_s3(): void
    {
        config()->set('filesystems.fichiers', 's3');
        $s3 = Storage::fake('s3');
        $local = Storage::fake('local');
        $this->connecterAdmin();

        $this->post('/api/v1/admin/etablissement/logo', ['logo' => UploadedFile::fake()->image('logo.png', 120, 120)], ['Accept' => 'application/json'])->assertOk();
        $this->assertCount(1, $s3->allFiles('etablissement'));
        $this->get('/api/v1/etablissement/logo')->assertOk();

        // Le PDF reprend le logo (copie temporaire lue depuis S3), puis l'export est déposé sur S3.
        $id = $this->postJson('/api/v1/exports', ['type' => 'comptes', 'format' => 'pdf'])->assertCreated()->assertJsonPath('data.statut.code', 'PRET')->json('data.id');
        $chemin = (string) Export::query()->whereKey((string) $id)->value('chemin');
        $s3->assertExists($chemin);
        $this->get("/api/v1/exports/{$id}/telechargement")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame([], $local->allFiles(), 'Rien n\'est écrit sur le disque du serveur');
    }
}
