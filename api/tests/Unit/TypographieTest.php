<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Pas de tiret cadratin (U+2014) dans les textes, gabarits, messages et documents
 * de l'API comme de l'interface (dossier ../spa) :
 * on préfère une virgule, deux-points, des parenthèses ou une reformulation.
 */
class TypographieTest extends TestCase
{
    private const CADRATIN = "\u{2014}";

    public function test_aucun_tiret_cadratin_dans_le_projet(): void
    {
        $racine = dirname(__DIR__, 2);
        $emplacements = ['app', 'config', 'database', 'lang', 'resources', 'routes', 'tests', 'docs', 'README.md', '.env.example', '../docs', '../README.md', '../render.yaml', '../Dockerfile', '../docker',
            '../spa/src', '../spa/e2e', '../spa/index.html', '../spa/README.md', '../spa/docs/captures/README.md'];
        $fautes = [];

        foreach ($emplacements as $emplacement) {
            $chemin = $racine.'/'.$emplacement;
            $fichiers = is_dir($chemin)
                ? new RecursiveIteratorIterator(new RecursiveDirectoryIterator($chemin, RecursiveDirectoryIterator::SKIP_DOTS))
                : (is_file($chemin) ? [new \SplFileInfo($chemin)] : []);
            foreach ($fichiers as $fichier) {
                if (! $fichier->isFile() || ! in_array($fichier->getExtension(), ['php', 'md', 'css', 'html', 'txt', 'json', 'yaml', 'yml', 'sh', 'conf', 'ini', 'modele', 'example', 'ts', 'tsx', ''], true)) {
                    continue;
                }
                foreach (file($fichier->getPathname()) ?: [] as $numero => $ligne) {
                    if (str_contains($ligne, self::CADRATIN)) {
                        $fautes[] = str_replace($racine.'/', '', $fichier->getPathname()).':'.($numero + 1);
                    }
                }
            }
        }

        $this->assertSame([], $fautes, 'Tiret cadratin trouvé : '.implode(', ', $fautes));
    }
}
