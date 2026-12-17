<?php

declare(strict_types=1);

namespace Phil\DevTools\Skeleton;

use Phil\DevTools\Exception\DirectoryOutsideRoot;

/**
 * The directory `phil-dev new` writes a package in, held inside the root.
 *
 * The lesson of the path traversal Copier 9.15.2 fixed: a generator never writes outside its target. The directory
 * given is refused when it is absolute, when a segment climbs with `..`, or when the part of it that already exists
 * resolves, links followed, outside the root.
 */
final readonly class PackageDirectory
{
    /**
     * The absolute directory, the root's real path followed by the segments of `$relative`.
     *
     * @throws DirectoryOutsideRoot
     */
    public static function inside(string $root, string $relative): string
    {
        if (1 === preg_match('#^(?:[/\\\\]|[A-Za-z]:)#', $relative) || 1 === preg_match('/[\x00-\x1f\x7f]/', $relative)) {
            throw new DirectoryOutsideRoot(\sprintf('The directory "%s" must be relative to the root, in plain characters.', addcslashes($relative, "\x00..\x1f\x7f")));
        }

        $segments = array_values(array_diff(explode('/', strtr($relative, '\\', '/')), ['', '.']));

        if (\in_array('..', $segments, true)) {
            throw new DirectoryOutsideRoot(\sprintf('The directory "%s" climbs out of the root with "..".', $relative));
        }

        $real = (string) realpath($root);
        $path = $real;

        foreach ($segments as $segment) {
            $path .= '/'.$segment;

            // What does not exist yet, mkdir makes inside its parent; a dangling link resolves to nothing and is refused.
            if (!is_link($path) && !file_exists($path)) {
                continue;
            }

            $resolved = realpath($path);

            if (false === $resolved || !str_starts_with($resolved.'/', $real.'/')) {
                throw new DirectoryOutsideRoot(\sprintf('The directory "%s" leads out of the root through a symbolic link.', $relative));
            }
        }

        return implode('/', [$real, ...$segments]);
    }
}
