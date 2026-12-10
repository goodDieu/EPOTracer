<?php

namespace App\Support\Courriels;

use App\Models\Etablissement;
use App\Models\Utilisateur;
use Illuminate\Mail\Message;
use Illuminate\Notifications\Messages\MailMessage;
use Throwable;

/**
 * Mise en forme commune de tous les e-mails d'EPOTracer :
 * objet « [EPOTracer] … », salutation personnalisée, expéditeur, adresse de réponse,
 * données de marque (établissement, logo, lien vers les préférences).
 */
final class Courriel
{
    public const PREFIXE = '[EPOTracer] ';

    public const LOGO = 'courriels/logo.jpeg';

    /** Nouveau message, déjà personnalisé pour son destinataire. */
    public static function nouveau(object $destinataire, string $objet, ?string $etiquette = null): MailMessage
    {
        $message = (new MailMessage)
            ->subject(self::objet($objet))
            ->greeting(self::salutation($destinataire))
            ->salutation('L\'équipe EPOTracer')
            ->markdown('notifications::email', ['etiquette' => $etiquette]);

        $etablissement = self::etablissement();
        $nomExpediteur = $etablissement?->nom_expediteur ?: (string) config('mail.from.name');
        $adresse = (string) config('mail.from.address');
        if ($adresse !== '') {
            $message->from($adresse, $nomExpediteur);
        }

        // Adresse de réponse : celle du .env, sinon l'e-mail renseigné dans les réglages de l'établissement.
        if (! self::reponseConfiguree() && $etablissement?->email_expediteur) {
            $message->replyTo($etablissement->email_expediteur, $nomExpediteur);
        }

        return $message;
    }

    public static function objet(string $objet): string
    {
        return str_starts_with($objet, self::PREFIXE) ? $objet : self::PREFIXE.$objet;
    }

    public static function salutation(object $destinataire): string
    {
        $prenom = $destinataire instanceof Utilisateur ? trim((string) $destinataire->prenom) : '';

        return $prenom !== '' ? 'Bonjour '.$prenom.',' : 'Bonjour,';
    }

    /** Lien absolu vers un écran de l'application web. */
    public static function lien(string $chemin = '/'): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/'.ltrim($chemin, '/');
    }

    /** Libellé du bouton selon l'écran visé : plus parlant qu'un « Ouvrir » générique. */
    public static function libelleAction(?string $chemin, string $categorie = 'information'): string
    {
        $chemin = (string) parse_url((string) $chemin, PHP_URL_PATH);
        $libelles = [
            '/equipes' => 'Voir mes équipes',
            '/reunions' => 'Voir mes réunions',
            '/soutenances' => 'Voir les soutenances',
            '/rapports-approvisionnement' => 'Voir les rapports d\'approvisionnement',
            '/rapports' => 'Lire les rapports',
            '/sujets-departement' => 'Donner mon avis',
            '/sujets' => 'Voir le sujet',
            '/mes-sujets' => 'Voir mes sujets',
            '/idees' => 'Voir mes idées',
            '/validation-sujets' => 'Examiner les sujets',
            '/equipes-encadrees' => 'Voir les équipes encadrées',
            '/parrainages' => 'Voir les parrainages',
            '/documents-partages' => 'Consulter les documents',
            '/approvisionnements' => 'Voir les approvisionnements',
            '/remises' => 'Voir les remises de matériel',
            '/inventaire' => 'Ouvrir l\'inventaire',
            '/materiel' => 'Voir mon matériel',
            '/signalements' => 'Traiter le signalement',
            '/demandes-entreprises' => 'Examiner la demande',
            '/utilisateurs' => 'Vérifier le compte',
            '/exports' => 'Télécharger l\'export',
            '/listes-achat' => 'Voir les listes d\'achat',
            '/notifications' => 'Voir mes notifications',
            '/projets-anterieurs' => 'Voir les projets publiés',
        ];
        foreach ($libelles as $prefixe => $libelle) {
            if ($chemin === $prefixe || str_starts_with($chemin, $prefixe.'/')) {
                return $libelle;
            }
        }
        if (str_starts_with($chemin, '/projets/')) {
            return 'Ouvrir le projet';
        }

        return $categorie === 'action' ? 'Traiter dans EPOTracer' : 'Ouvrir EPOTracer';
    }

    /**
     * Données de marque partagées par tous les gabarits d'e-mail.
     *
     * @return array{nom: string, sigle: string|null, preferences: string, repondre: bool, application: string}
     */
    public static function marque(): array
    {
        $etablissement = self::etablissement();

        return [
            'application' => 'EPOTracer',
            'nom' => $etablissement->nom ?? (string) config('app.name'),
            'sigle' => $etablissement?->sigle,
            'preferences' => self::lien('/preferences'),
            'repondre' => self::reponseConfiguree() || (bool) $etablissement?->email_expediteur,
        ];
    }

    /**
     * Source du logo.
     * - En SMTP : pièce jointe en ligne (CID), qui s'affiche même si l'application n'est accessible qu'en interne.
     * - Avec l'API Brevo (qui ne gère pas les images en ligne) : URL publique de l'application (APP_URL).
     * - Pour les aperçus : image intégrée (data URI).
     * MAIL_LOGO=integre|url force l'un des deux modes.
     */
    public static function logo(?Message $message = null): string
    {
        $fichier = public_path(self::LOGO);

        if ($message !== null && self::logoParUrl()) {
            return rtrim((string) config('app.url'), '/').'/'.self::LOGO;
        }
        if ($message !== null) {
            return $message->embed($fichier);
        }

        return 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($fichier));
    }

    private static function logoParUrl(): bool
    {
        $mode = (string) config('mail.logo');

        return $mode === 'url' || ($mode !== 'integre' && config('mail.default') === 'brevo');
    }

    /** Retire d'un message d'erreur SMTP tout ce qui pourrait trahir un secret (identifiant, clé). */
    public static function assainir(string $texte): string
    {
        foreach (['mail.mailers.smtp.username', 'mail.mailers.smtp.password', 'mail.mailers.brevo.key'] as $cle) {
            $secret = (string) config($cle);
            if ($secret !== '') {
                $texte = str_replace($secret, '***', $texte);
            }
        }

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $texte)), 0, 500);
    }

    /** Masque une adresse pour les journaux : a***@exemple.bf */
    public static function masquer(string $adresse): string
    {
        [$local, $domaine] = array_pad(explode('@', $adresse, 2), 2, '');

        return mb_substr($local, 0, 1).'***'.($domaine !== '' ? '@'.$domaine : '');
    }

    private static function reponseConfiguree(): bool
    {
        return (string) config('mail.reply_to.address') !== '';
    }

    private static function etablissement(): ?Etablissement
    {
        try {
            return Etablissement::query()->first();
        } catch (Throwable) {
            return null;
        }
    }
}
