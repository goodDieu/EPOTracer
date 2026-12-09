<?php

namespace App\Console\Commands;

use App\Support\Courriels\Apercus;
use Illuminate\Console\Command;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\File;

/** Enregistre un aperçu HTML (et texte) de chaque e-mail dans docs/courriels. */
class ApercusCourriels extends Command
{
    protected $signature = 'app:apercus-courriels {--dossier=docs/courriels : Dossier de destination, relatif à la racine de l\'API}';

    protected $description = 'Génère les aperçus HTML et texte de tous les e-mails EPOTracer (données fictives, rien n\'est envoyé)';

    public function handle(): int
    {
        $dossier = base_path((string) $this->option('dossier'));
        File::ensureDirectoryExists($dossier);
        $liens = [];

        foreach (Apercus::tous() as $cle => ['titre' => $titre, 'message' => $message]) {
            File::put($dossier.'/'.$cle.'.html', (string) $message->render());
            File::put($dossier.'/'.$cle.'.txt', self::texte($message));
            $liens[] = '<li><a href="'.$cle.'.html">'.e($titre).'</a> · <a href="'.$cle.'.txt">texte</a> — <code>'.e((string) $message->subject).'</code></li>';
            $this->line('  '.$cle);
        }

        File::put($dossier.'/index.html', '<!doctype html><meta charset="utf-8"><title>Aperçus des e-mails EPOTracer</title>'
            .'<body style="font-family:system-ui;max-width:760px;margin:40px auto;line-height:1.7"><h1>Aperçus des e-mails EPOTracer</h1><ul>'.implode('', $liens).'</ul></body>');
        $this->info(count($liens).' aperçus enregistrés dans '.$dossier);

        return self::SUCCESS;
    }

    private static function texte(MailMessage $message): string
    {
        return (string) app(Markdown::class)->renderText((string) $message->markdown, $message->data());
    }
}
