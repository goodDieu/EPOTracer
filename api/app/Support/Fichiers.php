<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Disque des fichiers de l'application (documents, logos, cahiers des charges, exports).
 * En local : storage/app/private. En production : stockage S3 privé (Supabase Storage),
 * car le disque des hébergeurs comme Render est effacé à chaque redéploiement.
 * Les fichiers ne sont jamais publics : ils passent par les routes protégées de l'API.
 */
final class Fichiers
{
    public static function nomDisque(): string
    {
        return (string) config('filesystems.fichiers', 'local');
    }

    public static function disque(): Filesystem
    {
        return Storage::disk(self::nomDisque());
    }

    /**
     * Chemin local lisible par les bibliothèques qui exigent un fichier (Dompdf, PhpWord) :
     * directement sur le disque local, sinon une copie temporaire supprimée en fin de requête.
     */
    public static function copieLocale(?string $chemin): ?string
    {
        if ($chemin === null || $chemin === '' || ! self::disque()->exists($chemin)) {
            return null;
        }
        if (config('filesystems.disks.'.self::nomDisque().'.driver') === 'local') {
            return self::disque()->path($chemin);
        }

        $temporaire = tempnam(sys_get_temp_dir(), 'epo').'.'.pathinfo($chemin, PATHINFO_EXTENSION);
        file_put_contents($temporaire, self::disque()->get($chemin));
        register_shutdown_function(static fn () => @unlink($temporaire));

        return $temporaire;
    }

    /** Dépose un fichier produit localement (export…) sur le disque des fichiers. */
    public static function deposer(string $chemin, string $fichierLocal): void
    {
        $flux = fopen($fichierLocal, 'rb');
        if ($flux === false) {
            throw new \RuntimeException('Fichier introuvable : '.basename($fichierLocal));
        }
        try {
            self::disque()->writeStream($chemin, $flux);
        } finally {
            if (is_resource($flux)) {
                fclose($flux);
            }
        }
    }
}
