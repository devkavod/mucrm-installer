<?php

namespace MUCRM\Installer\Console;

/**
 * Lista de etapas: cada etapa aparece com o spinner enquanto roda e termina numa linha
 * "✓ rótulo ...... 1.2s" (ou "✗"). O tempo é o real, medido entre start() e done()/fail().
 *
 * Fora de terminal interativo, nada é animado: só as linhas de resultado são impressas.
 */
final class Progress
{
    private Spinner $spinner;
    private ?string $label = null;
    private string $detail = '';
    private float $startedAt = 0.0;

    public function __construct(private Output $output)
    {
        $this->spinner = new Spinner($output);
    }

    /** Começa uma etapa (encerra como concluída a que estiver em andamento). */
    public function start(string $label, string $detail = ''): void
    {
        if ($this->label !== null) {
            $this->done();
        }

        $this->label = $label;
        $this->detail = $detail;
        $this->startedAt = microtime(true);
        $this->spinner->draw($label, $detail, 0.0, true);
    }

    /** Muda o rótulo e/ou o detalhe da etapa atual (ex.: "3/5 devkavod/mucrm-framework"). */
    public function update(?string $label = null, ?string $detail = null): void
    {
        if ($this->label === null) {
            return;
        }

        $this->label = $label ?? $this->label;
        $this->detail = $detail ?? $this->detail;
        $this->tick();
    }

    /** Avança a animação; chamar com frequência durante operações longas. */
    public function tick(): void
    {
        if ($this->label !== null) {
            $this->spinner->draw($this->label, $this->detail, microtime(true) - $this->startedAt);
        }
    }

    /** Conclui a etapa atual; $label substitui o rótulo na linha final. Devolve a duração. */
    public function done(?string $label = null): float
    {
        return $this->finish('ok', 'green', $label);
    }

    /** Marca a etapa atual como falha. */
    public function fail(?string $label = null): float
    {
        return $this->finish('fail', 'red', $label);
    }

    /** Etapa instantânea, já concluída (sem tempo). */
    public function ok(string $label): void
    {
        $this->spinner->clear();
        $this->result('ok', 'green', $label, '');
    }

    /** Etapa instantânea que falhou. */
    public function failed(string $label): void
    {
        $this->spinner->clear();
        $this->result('fail', 'red', $label, '');
    }

    /** Rótulo da etapa em andamento (null quando não há). */
    public function current(): ?string
    {
        return $this->label;
    }

    /** Apaga a animação sem concluir a etapa (antes de escrever outra coisa no terminal). */
    public function pause(): void
    {
        $this->spinner->clear();
    }

    /** 0.4s, 12.3s, 1m 05s. */
    public static function duration(float $seconds): string
    {
        if ($seconds < 60) {
            return number_format($seconds, 1, '.', '') . 's';
        }

        return sprintf('%dm %02ds', intdiv((int) $seconds, 60), (int) $seconds % 60);
    }

    private function finish(string $symbol, string $color, ?string $label): float
    {
        if ($this->label === null) {
            return 0.0;
        }

        $elapsed = microtime(true) - $this->startedAt;
        $this->spinner->clear();
        $this->result($symbol, $color, $label ?? $this->label, self::duration($elapsed));
        $this->label = null;
        $this->detail = '';

        return $elapsed;
    }

    private function result(string $symbol, string $color, string $label, string $time): void
    {
        $width = $this->output->contentWidth();
        $label = Output::fit($label, $width - 2 - ($time === '' ? 0 : Output::length($time) + 2));
        $gap = max(2, $width - 2 - Output::length($label) - Output::length($time));

        $this->output->line(
            '  ' . $this->output->style($this->output->symbol($symbol), $color, 'bold') . ' ' . $label
            . ($time === '' ? '' : str_repeat(' ', $gap) . $this->output->style($time, 'muted'))
        );
    }
}
