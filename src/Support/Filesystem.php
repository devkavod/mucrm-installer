<?php

namespace MUCRM\Installer\Support;

/**
 * Remoção da pasta de um projeto cuja criação falhou. Só é chamada para uma pasta
 * que não existia antes da instalação; links simbólicos e junctions são removidos
 * sem entrar no destino (repositórios "path" do Composer criam esses links em vendor/).
 */
final class Filesystem
{
    /**
     * Remove $directory, filha direta de $parent. Devolve a lista do que não pôde ser removido.
     *
     * @return list<string>
     */
    public static function removeDirectory(string $directory, string $parent): array
    {
        $real = realpath($directory);
        $realParent = realpath($parent);

        // Trava de segurança: só apaga uma pasta que esteja exatamente dentro de $parent.
        if ($real === false || $realParent === false || dirname($real) !== $realParent) {
            return [$directory];
        }

        $failures = [];
        self::remove($real, $failures);

        return $failures;
    }

    /** @param list<string> $failures */
    private static function remove(string $path, array &$failures): void
    {
        if (is_link($path) || self::isJunction($path)) {
            // Link: remove só o link, nunca o conteúdo do destino.
            if (!(DIRECTORY_SEPARATOR === '\\' && is_dir($path) ? @rmdir($path) : @unlink($path))) {
                $failures[] = $path;
            }

            return;
        }

        if (!is_dir($path)) {
            if (!@unlink($path)) {
                // Arquivos somente leitura (ex.: objetos do .git) não saem no Windows sem isso.
                @chmod($path, 0666);

                if (!@unlink($path)) {
                    $failures[] = $path;
                }
            }

            return;
        }

        $entries = @scandir($path);

        if ($entries === false) {
            $failures[] = $path;

            return;
        }

        foreach ($entries as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::remove($path . DIRECTORY_SEPARATOR . $entry, $failures);
            }
        }

        if (!@rmdir($path)) {
            $failures[] = $path;
        }
    }

    /** Junction do Windows: is_dir() diz que é pasta, mas lstat() não tem o bit de diretório. */
    private static function isJunction(string $path): bool
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return false;
        }

        clearstatcache(true, $path);

        if (!is_dir($path) || is_link($path)) {
            return false;
        }

        $stat = @lstat($path);

        return is_array($stat) && ($stat['mode'] & 0xF000) !== 0x4000;
    }
}
