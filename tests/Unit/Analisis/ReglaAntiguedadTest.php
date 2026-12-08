<?php

namespace Tests\Unit\Analisis;

use App\Models\CatalogoHardware;
use App\Models\Componente;
use App\Repositories\RepositorioCatalogo;
use App\Services\Analisis\ReglaAntiguedad;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pruebas de la sugerencia por antigüedad (RF-ANA-02).
 *
 * Los casos salen de la matriz del apartado 7.2 del Plan de Pruebas: el flujo
 * normal, los dos lados del umbral, la ausencia de una generación posterior y
 * el componente sin vínculo al catálogo.
 *
 * El repositorio del catálogo es un doble y la antigüedad del componente se
 * fija a mano, así que la regla se prueba sin base de datos y sin que el
 * resultado dependa del día en que se corran las pruebas.
 */
class ReglaAntiguedadTest extends TestCase
{
    private const UMBRAL = 36;

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    #[Test]
    public function avisa_cuando_supera_el_umbral_y_existe_una_generacion_posterior(): void
    {
        $resultado = $this->regla(hayPosterior: true)
            ->evaluar($this->componente(meses: 40, anio: 2020));

        $this->assertNotNull($resultado);
        $this->assertSame(40, $resultado['meses']);
    }

    /**
     * RF-ANA-02 dice «superen el umbral», así que la comparación es estricta:
     * a los 36 meses justos todavía no corresponde avisar.
     */
    #[Test]
    public function en_el_umbral_exacto_no_avisa(): void
    {
        $this->assertNull(
            $this->regla(hayPosterior: true)->evaluar($this->componente(meses: 36, anio: 2020))
        );
    }

    #[Test]
    public function un_mes_por_encima_del_umbral_si_avisa(): void
    {
        $this->assertNotNull(
            $this->regla(hayPosterior: true)->evaluar($this->componente(meses: 37, anio: 2020))
        );
    }

    /**
     * La antigüedad sola no alcanza: sugerir un cambio sin tener a qué
     * cambiarse sería ruido.
     */
    #[Test]
    public function no_avisa_si_el_catalogo_no_tiene_una_generacion_posterior(): void
    {
        $this->assertNull(
            $this->regla(hayPosterior: false)->evaluar($this->componente(meses: 40, anio: 2020))
        );
    }

    /** RF-ANA-11: sin ficha del catálogo no hay con qué comparar. */
    #[Test]
    public function no_evalua_un_componente_sin_vinculo_al_catalogo(): void
    {
        $componente = Mockery::mock(Componente::class)->makePartial();
        $componente->shouldReceive('antiguedadEnMeses')->andReturn(40);
        $componente->setRelation('catalogo', null);

        $this->assertNull($this->regla(hayPosterior: true)->evaluar($componente));
    }

    /** RF-ANA-08: la alerta tiene que exponer el fundamento que la originó. */
    #[Test]
    public function el_fundamento_trae_los_meses_el_umbral_y_el_anio_de_la_generacion(): void
    {
        $resultado = $this->regla(hayPosterior: true)
            ->evaluar($this->componente(meses: 48, anio: 2019));

        $this->assertSame(
            ['meses', 'umbral', 'anio_generacion'],
            array_keys($resultado)
        );
        $this->assertSame(48, $resultado['meses']);
        $this->assertSame(self::UMBRAL, $resultado['umbral']);
        $this->assertSame(2019, $resultado['anio_generacion']);
    }

    /**
     * RF-ANA-06: el umbral se configura sin tocar el código, así que el mismo
     * componente tiene que dar resultados distintos según el valor recibido.
     */
    #[Test]
    public function el_umbral_configurado_cambia_el_resultado(): void
    {
        $this->assertNotNull(
            $this->regla(hayPosterior: true, umbral: 36)->evaluar($this->componente(meses: 40, anio: 2020))
        );
        $this->assertNull(
            $this->regla(hayPosterior: true, umbral: 48)->evaluar($this->componente(meses: 40, anio: 2020))
        );
    }

    private function regla(bool $hayPosterior, int $umbral = self::UMBRAL): ReglaAntiguedad
    {
        $catalogo = Mockery::mock(RepositorioCatalogo::class);
        $catalogo->shouldReceive('existeGeneracionPosterior')->andReturn($hayPosterior);

        return new ReglaAntiguedad($catalogo, umbralMeses: $umbral);
    }

    /** Componente con la ficha del catálogo ya vinculada y la antigüedad fijada. */
    private function componente(int $meses, int $anio): Componente
    {
        $componente = Mockery::mock(Componente::class)->makePartial();
        $componente->shouldReceive('antiguedadEnMeses')->andReturn($meses);
        $componente->setRelation('catalogo', new CatalogoHardware([
            'tipo' => 'cpu',
            'modelo' => 'CPU de prueba',
            'categoria_rendimiento' => 3,
            'anio_lanzamiento' => $anio,
        ]));

        return $componente;
    }
}
