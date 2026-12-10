<?php

namespace Tests\Unit;

use App\Services\QrCode;
use chillerlan\QRCode\QRCode as Lecteur;
use Tests\TestCase;

class QrCodeTest extends TestCase
{
    public function test_le_qr_code_contient_l_adresse_de_la_fiche_et_se_relit(): void
    {
        config()->set('app.frontend_url', 'https://epotracer.onrender.com/');
        $adresse = QrCode::adresseComposant('EPO-26-7FK2QA');
        $this->assertSame('https://epotracer.onrender.com/etiquette/EPO-26-7FK2QA', $adresse);

        $png = QrCode::png($adresse);
        $this->assertStringStartsWith('data:image/png;base64,', $png);
        $fichier = tempnam(sys_get_temp_dir(), 'qr').'.png';
        file_put_contents($fichier, base64_decode(substr($png, strlen('data:image/png;base64,'))));
        $this->assertSame($adresse, (string) (new Lecteur)->readFromFile($fichier));
        @unlink($fichier);
    }
}
