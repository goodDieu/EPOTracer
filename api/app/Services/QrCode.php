<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode as Generateur;
use chillerlan\QRCode\QROptions;

/**
 * QR code des étiquettes de composants. Il contient l'adresse de la fiche du composant
 * dans l'application : l'appareil photo de n'importe quel téléphone l'ouvre directement
 * (connexion requise, droits vérifiés). Le Code 128 reste imprimé pour les douchettes 1D.
 */
final class QrCode
{
    /** Adresse absolue de la fiche d'un composant, encodée dans le QR code. */
    public static function adresseComposant(string $identifiant): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/etiquette/'.rawurlencode($identifiant);
    }

    /** Image PNG en data URI (Dompdf l'intègre sans accès réseau). */
    public static function png(string $contenu, int $echelle = 4): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::CUSTOM,
            'outputInterface' => QRGdImagePNG::class,
            'eccLevel' => EccLevel::M,
            'scale' => $echelle,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'outputBase64' => false,
        ]);

        return 'data:image/png;base64,'.base64_encode((string) (new Generateur($options))->render($contenu));
    }
}
