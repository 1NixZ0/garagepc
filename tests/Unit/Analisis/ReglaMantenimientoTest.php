<?php

namespace Tests\Unit\Analisis;

use App\Models\Componente;
use App\Models\Intervencion;
use App\Services\Analisis\ReglaMantenimiento;
use Illuminate\Database\Eloquent\Collection;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Pruebas del aviso de mantenimiento preventivo (RF-ANA-07).
 *
 * Los meses desde la última intervención se fijan a mano en vez de calcularse,
 * porque Componente::mesesDesdeUltimaIntervencion() consulta la base de datos
 * aunque la relación ya esté cargada. Fijarlos mantiene la prueba unitaria y
 * deja el resultado atado a la entrada y no al día en que se ejecute.
 */
class ReglaMantenimientoTest extends TestCase
{
    private const UMBRAL = 6;

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    #[Test]
    public function avisa_cuando_pasaron_mas_meses_que_el_umbral(): void
    {
        $resultado = $this->regla()->evaluar(
            $this->componente(desdeUltima: 8, antiguedad: 40, intervenciones: 3)
        );

        $this->assertNotNull($resultado);
        $this->assertSame(8, $resultado['meses_sin_intervencion']);
    }

    /** Borde inferior: a los 6 meses justos todavía no corresponde avisar. */
    #[Test]
    public function en_el_umbral_exacto_no_avisa(): void
    {
        $this->assertNull(
            $this->regla()->evaluar($this->componente(desdeUltima: 6, antiguedad: 40, intervenciones: 2))
        );
    }

    #[Test]
    public function un_mes_por_encima_del_umbral_si_avisa(): void
    {
        $this->assertNotNull(
            $this->regla()->evaluar($this->componente(desdeUltima: 7, antiguedad: 40, intervenciones: 2))
        );
    }

    /**
     * RF-ANA-10: al registrar una intervención nueva la condición deja de
     * verificarse, así que el aviso se retira solo en la corrida siguiente.
     */
    #[Test]
    public function una_intervencion_reciente_retira_el_aviso(): void
    {
        $this->assertNull(
            $this->regla()->evaluar($this->componente(desdeUltima: 1, antiguedad: 40, intervenciones: 4))
        );
    }

    /**
     * Divergencia con el plan. La matriz del apartado 7.2 previó que un
     * componente sin ninguna intervención no generara aviso. La regla hace lo
     * contrario a propósito: cuenta desde la fecha de compra, porque una pieza
     * de más de tres años sin un solo registro es justamente el caso que el
     * aviso preventivo busca cubrir. Esta prueba fija el comportamiento real.
     */
    #[Test]
    public function sin_ninguna_intervencion_cuenta_desde_la_fecha_de_compra(): void
    {
        $resultado = $this->regla()->evaluar(
            $this->componente(desdeUltima: null, antiguedad: 40, intervenciones: 0)
        );

        $this->assertNotNull($resultado);
        $this->assertSame(40, $resultado['meses_sin_intervencion']);
        $this->assertSame(0, $resultado['intervenciones']);
    }

    #[Test]
    public function una_pieza_nueva_sin_intervenciones_no_avisa(): void
    {
        $this->assertNull(
            $this->regla()->evaluar($this->componente(desdeUltima: null, antiguedad: 2, intervenciones: 0))
        );
    }

    /** RF-ANA-08: la alerta tiene que exponer el fundamento que la originó. */
    #[Test]
    public function el_fundamento_trae_los_meses_el_umbral_y_la_cantidad_de_registros(): void
    {
        $resultado = $this->regla()->evaluar(
            $this->componente(desdeUltima: 14, antiguedad: 40, intervenciones: 5)
        );

        $this->assertSame(
            ['meses_sin_intervencion', 'umbral', 'intervenciones'],
            array_keys($resultado)
        );
        $this->assertSame(14, $resultado['meses_sin_intervencion']);
        $this->assertSame(self::UMBRAL, $resultado['umbral']);
        $this->assertSame(5, $resultado['intervenciones']);
    }

    /**
     * RF-ANA-06: el umbral se configura sin tocar el código, así que el mismo
     * componente tiene que dar resultados distintos según el valor recibido.
     */
    #[Test]
    public function el_umbral_configurado_cambia_el_resultado(): void
    {
        $componente = fn () => $this->componente(desdeUltima: 8, antiguedad: 40, intervenciones: 3);

        $this->assertNotNull((new ReglaMantenimiento(6))->evaluar($componente()));
        $this->assertNull((new ReglaMantenimiento(12))->evaluar($componente()));
    }

    private function regla(): ReglaMantenimiento
    {
        return new ReglaMantenimiento(self::UMBRAL);
    }

    /**
     * Componente con la bitácora ya cargada y los dos cálculos de fecha fijados.
     *
     * @param  int|null  $desdeUltima  Meses desde la última intervención; null si no hay ninguna.
     */
    private function componente(?int $desdeUltima, int $antiguedad, int $intervenciones): Componente
    {
        $componente = Mockery::mock(Componente::class)->makePartial();
        $componente->shouldReceive('mesesDesdeUltimaIntervencion')->andReturn($desdeUltima);
        $componente->shouldReceive('antiguedadEnMeses')->andReturn($antiguedad);

        $componente->setRelation('intervenciones', new Collection(
            array_map(
                fn () => new Intervencion(['tipo' => 'limpieza']),
                array_fill(0, $intervenciones, null)
            )
        ));

        return $componente;
    }
}
