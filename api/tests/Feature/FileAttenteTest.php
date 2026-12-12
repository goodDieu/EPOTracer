<?php

namespace Tests\Feature;

use App\Notifications\CourrielTest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Tout ce qui passe par la file d'attente (e-mails, exports) doit aller dans la file que le worker de production
 * écoute : connexion « database » par défaut, file « default » (docker/supervisord.conf : queue:work sans --queue).
 * Une file ou une connexion personnalisée ferait attendre les e-mails indéfiniment.
 */
class FileAttenteTest extends TestCase
{
    /** @return list<class-string> */
    private function classesEnFile(): array
    {
        $classes = [];
        foreach (Finder::create()->files()->in([app_path('Notifications'), app_path('Jobs')])->name('*.php') as $fichier) {
            $classe = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($fichier->getRealPath(), strlen(app_path()) + 1));
            if (! class_exists($classe)) {
                continue;
            }
            $reflexion = new ReflectionClass($classe);
            if (! $reflexion->isAbstract() && $reflexion->implementsInterface(ShouldQueue::class)) {
                $classes[] = $classe;
            }
        }

        return $classes;
    }

    public function test_chaque_envoi_differe_utilise_la_file_ecoutee_par_le_worker(): void
    {
        $classes = $this->classesEnFile();
        $this->assertNotEmpty($classes);

        foreach ($classes as $classe) {
            $instance = (new ReflectionClass($classe))->newInstanceWithoutConstructor();
            $file = property_exists($instance, 'queue') ? $instance->queue : null;
            $connexion = property_exists($instance, 'connection') ? $instance->connection : null;
            $this->assertContains($file, [null, 'default'], "{$classe} : file non écoutée par le worker");
            $this->assertContains($connexion, [null, 'database'], "{$classe} : connexion non écoutée par le worker");
            if ($instance instanceof Notification && method_exists($instance, 'viaQueues')) {
                foreach ((array) $instance->viaQueues() as $canal => $file) {
                    $this->assertContains($file, [null, 'default'], "{$classe} ({$canal}) : file « {$file} » non écoutée");
                }
            }
        }
    }

    public function test_le_worker_de_production_ecoute_la_file_par_defaut(): void
    {
        // Production : connexion database imposée par l'image comme par le Blueprint.
        $this->assertStringContainsString('QUEUE_CONNECTION=database', (string) file_get_contents(base_path('../Dockerfile')));
        $this->assertMatchesRegularExpression('/key: QUEUE_CONNECTION\s+value: database/', (string) file_get_contents(base_path('../render.yaml')));
        $conf = (string) file_get_contents(base_path('../docker/supervisord.conf'));
        $this->assertMatchesRegularExpression('/^command=php \/var\/www\/api\/artisan queue:work(?!.*--queue=)(?!.*--quiet).*$/m', $conf, 'queue:work sans --queue ni --quiet');
        $this->assertNotContains(CourrielTest::class, $this->classesEnFile(), 'Le test d\'envoi reste immédiat (diagnostic de Brevo)');
    }
}
