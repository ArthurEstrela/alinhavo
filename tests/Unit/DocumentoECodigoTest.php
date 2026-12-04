<?php

namespace Tests\Unit;

use App\Support\CodigoBarras;
use App\Support\Dinheiro;
use App\Support\Documento;
use PHPUnit\Framework\TestCase;

class DocumentoECodigoTest extends TestCase
{
    public function test_cpf(): void
    {
        $this->assertTrue(Documento::cpfValido('123.456.789-09'));
        $this->assertFalse(Documento::cpfValido('123.456.789-00'));
        $this->assertFalse(Documento::cpfValido('111.111.111-11'));
        $this->assertSame('123.456.789-09', Documento::formatarCpf('12345678909'));
    }

    public function test_cnpj_numerico_e_alfanumerico(): void
    {
        $this->assertTrue(Documento::cnpjValido('12.345.678/0001-95'));
        $this->assertFalse(Documento::cnpjValido('12.345.678/0001-96'));
        // Exemplo da Receita Federal para o CNPJ alfanumérico.
        $this->assertTrue(Documento::cnpjValido('12.ABC.345/01DE-35'));
        $this->assertTrue(Documento::cnpjValido('12abc34501de35'));
        $this->assertFalse(Documento::cnpjValido('12.ABC.345/01DE-36'));
        $this->assertSame('12.ABC.345/01DE-35', Documento::formatarCnpj('12ABC34501DE35'));
        $this->assertSame('12ABC34501DE35', Documento::completarCnpj('12ABC34501DE'));
    }

    public function test_codigo_de_barras(): void
    {
        $this->assertTrue(CodigoBarras::gtinValido('7891000001011'));
        $this->assertFalse(CodigoBarras::gtinValido('7891000001012'));
        $this->assertFalse(CodigoBarras::gtinValido('SEM GTIN'));

        $interno = CodigoBarras::interno(42);
        $this->assertSame(13, strlen($interno));
        $this->assertStringStartsWith('2', $interno);
        $this->assertTrue(CodigoBarras::gtinValido($interno));
    }

    public function test_dinheiro(): void
    {
        $this->assertSame('1234.56', Dinheiro::normalizar('1.234,56'));
        $this->assertSame('49.90', Dinheiro::normalizar('R$ 49,90'));
        $this->assertSame('49.90', Dinheiro::normalizar('49.9'));
        $this->assertSame(49.90, Dinheiro::precoSugerido(24.90, 100));
        $this->assertSame(139.90, Dinheiro::precoSugerido(69.90, 100));
        $this->assertSame(70.90, Dinheiro::precoSugerido(35.04, 100));
    }
}
