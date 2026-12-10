<?php

namespace Tests\Unit;

use App\Support\DianListado;
use PHPUnit\Framework\TestCase;

class DianListadoResponseDianTest extends TestCase
{
    public function test_cadena_vacia_no_se_guarda_como_json(): void
    {
        $this->assertNull(DianListado::normalizarResponseDian(''));
        $this->assertNull(DianListado::normalizarResponseDian('   '));
        $this->assertNull(DianListado::normalizarResponseDian(null));
        $this->assertNull(DianListado::normalizarResponseDian(false));
    }

    public function test_json_valido_se_conserva(): void
    {
        $soap = '{"Envelope":{"Body":{}}}';
        $this->assertSame($soap, DianListado::normalizarResponseDian($soap));
        $this->assertSame('{"a":1}', DianListado::normalizarResponseDian(['a' => 1]));
    }

    public function test_texto_plano_se_envuelve_en_json(): void
    {
        $out = DianListado::normalizarResponseDian('Procesado Correctamente.');
        $this->assertNotNull($out);
        $decoded = json_decode($out, true);
        $this->assertSame('Procesado Correctamente.', $decoded['message'] ?? null);
    }

    public function test_detecta_trackid_inexistente_codigo_66(): void
    {
        $resultado = [
            'ResponseDian' => [
                'Envelope' => [
                    'Body' => [
                        'GetStatusResponse' => [
                            'GetStatusResult' => [
                                'IsValid' => 'false',
                                'StatusCode' => '66',
                                'StatusDescription' => 'TrackId no existe en los registros de la DIAN.',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->assertTrue(DianListado::esTrackIdInexistente($resultado));
        $this->assertSame('pendiente', DianListado::estado($resultado));
    }
}
