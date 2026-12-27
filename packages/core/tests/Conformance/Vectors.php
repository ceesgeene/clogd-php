<?php

declare(strict_types=1);

namespace Clogd\Tests\Core\Conformance;

use Clogd\Profile;

/**
 * Loads the shared conformance vectors.
 *
 * These are the JSON files that clogd/spec builds from its YAML, read through Clogd\Spec.
 * CLOGD_VECTORS points at another file or directory instead, e.g. the conformance/vectors
 * directory of a spec checkout.
 */
final class Vectors
{
    /** @return array<string, array{array<string, mixed>}> name => [vector], for a data provider */
    public static function all(): array
    {
        $out = [];
        foreach (self::files() as $file => $json) {
            $vectors = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            foreach ($vectors as $vector) {
                $name = $file . ': ' . $vector['name'];
                $out[$name] = [$vector];
            }
        }
        return $out;
    }

    /**
     * Returns the profiles to load a vector with, or null when $implemented cannot run it.
     *
     * A vector with "implements" gets exactly those; any other gets all of $implemented.
     *
     * @param array<string, mixed> $vector
     * @param list<Profile> $implemented
     *
     * @return list<Profile>|null
     */
    public static function profiles(array $vector, array $implemented): ?array
    {
        $needed = array_map(Profile::tryFrom(...), [$vector['profile'] ?? 'core', ...$vector['implements'] ?? []]);
        foreach ($needed as $profile) {
            if ($profile === null || !in_array($profile, $implemented, true)) {
                return null;
            }
        }
        return isset($vector['implements']) ? array_map(Profile::from(...), $vector['implements']) : $implemented;
    }

    /** @return array<string, string> file name => JSON text, in name order */
    private static function files(): array
    {
        $path = getenv('CLOGD_VECTORS');
        if ($path === false || $path === '') {
            if (!class_exists(\Clogd\Spec::class)) {
                throw new \RuntimeException('No conformance vectors: install clogd/spec or set CLOGD_VECTORS.');
            }
            return \Clogd\Spec::vectors();
        }
        $files = is_file($path) ? [$path] : (glob(rtrim($path, '/') . '/*.json') ?: []);
        if ($files === []) {
            throw new \RuntimeException("No conformance vectors at $path.");
        }
        sort($files);
        $out = [];
        foreach ($files as $file) {
            $out[basename($file)] = (string) file_get_contents($file);
        }
        return $out;
    }
}
