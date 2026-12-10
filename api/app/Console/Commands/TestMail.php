<?php

namespace App\Console\Commands;

use App\Support\Courriels\EssaiEnvoi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** Envoie tout de suite un e-mail de test avec la configuration du .env et affiche le résultat. */
class TestMail extends Command
{
    protected $signature = 'app:test-mail {destinataire : Adresse qui recevra l\'e-mail de test}';

    protected $description = 'Envoie un e-mail de test EPOTracer avec le service configuré (Brevo SMTP…) et affiche l\'erreur éventuelle';

    public function handle(): int
    {
        $destinataire = trim((string) $this->argument('destinataire'));
        if (Validator::make(['e' => $destinataire], ['e' => 'required|email'])->fails()) {
            $this->error('Adresse invalide : '.$destinataire);

            return self::INVALID;
        }

        $config = EssaiEnvoi::configuration();
        $this->components->twoColumnDetail('Service', $config['service']);
        if ($config['service'] === 'smtp') {
            $this->components->twoColumnDetail('Serveur', $config['hote'].':'.$config['port']);
            $this->components->twoColumnDetail('Chiffrement', $config['chiffrement']);
            $this->components->twoColumnDetail('Identifiant SMTP', $config['identifiant_renseigne'] ? 'renseigné' : '<fg=red>manquant</>');
            $this->components->twoColumnDetail('Clé SMTP', $config['cle_renseignee'] ? 'renseignée' : '<fg=red>manquante</>');
        }
        if ($config['service'] === 'brevo') {
            $this->components->twoColumnDetail('Serveur', 'API Brevo (HTTPS, port 443)');
            $this->components->twoColumnDetail('Clé API Brevo', $config['cle_renseignee'] ? 'renseignée' : '<fg=red>manquante</>');
        }
        $this->components->twoColumnDetail('Expéditeur', $config['nom_expediteur'].' <'.$config['expediteur'].'>');

        $this->newLine();
        $this->line('Envoi vers '.$destinataire.'…');
        $resultat = EssaiEnvoi::envoyer($destinataire, 'la commande app:test-mail');

        if ($resultat['envoye']) {
            $this->components->info($resultat['message']);

            return self::SUCCESS;
        }

        $this->components->error('Échec de l\'envoi : '.$resultat['message']);
        if ($resultat['conseil'] !== null) {
            $this->components->warn($resultat['conseil']);
        }

        return self::FAILURE;
    }
}
