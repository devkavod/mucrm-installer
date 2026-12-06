<?php

namespace MUCRM\Installer\Support;

/**
 * Execução de comandos externos. A linha de comando passa pelo shell do sistema
 * (cmd.exe no Windows, /bin/sh nos demais), para que "composer" funcione também
 * quando é um .bat; cada argumento vai escapado com escapeshellarg().
 */
final class Process
{
    /**
     * Executa o comando e devolve [código de saída, saída (stdout + stderr)].
     *
     * @param list<string> $command
     * @return array{0: int, 1: string}
     */
    public static function capture(array $command, ?string $cwd = null): array
    {
        $output = '';
        $code = self::stream($command, $cwd, static function (string $chunk) use (&$output): void {
            $output .= $chunk;
        });

        return [$code ?? -1, $output];
    }

    /**
     * Executa o comando repassando a saída, linha a linha, para $onOutput.
     * Devolve o código de saída, ou null quando o processo nem pôde ser iniciado.
     * -1 indica processo encerrado sem código de saída (ex.: finalizado à força).
     *
     * @param list<string> $command
     * @param callable(string): void $onOutput
     */
    public static function stream(array $command, ?string $cwd, callable $onOutput): ?int
    {
        $descriptors = [
            0 => ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'r'],
            1 => ['pipe', 'w'],
        ];

        // stderr vai junto com stdout ("2>&1"): no Windows não há stream_select() para dois pipes.
        $process = @proc_open(self::commandLine($command) . ' 2>&1', $descriptors, $pipes, $cwd);

        if (!is_resource($process)) {
            return null;
        }

        while (true) {
            $chunk = fgets($pipes[1]);

            if ($chunk === false) {
                // EOF, ou leitura interrompida por um sinal (Ctrl+C): o processo filho também
                // recebeu o sinal, e proc_close() espera ele terminar.
                break;
            }

            $onOutput($chunk);
        }

        fclose($pipes[1]);

        return proc_close($process);
    }

    /**
     * Monta a linha de comando, com aspas só onde precisa. No Windows isso não é estética:
     * um .bat chamado entre aspas ("composer") recebe %~dp0 errado e não acha o composer.phar.
     *
     * @param list<string> $command
     */
    public static function commandLine(array $command): string
    {
        $safe = DIRECTORY_SEPARATOR === '\\' ? '/^[A-Za-z0-9_.\/:=@+,\\\\-]+$/' : '/^[A-Za-z0-9_.\/:=@+,-]+$/';

        return implode(' ', array_map(
            static fn (string $arg): string => preg_match($safe, $arg) ? $arg : escapeshellarg($arg),
            $command,
        ));
    }
}
