<?php

declare(strict_types=1);

namespace Phil\DevTools\Process;

use Phil\DevTools\Files;
use Random\Randomizer;
use RuntimeException;

/**
 * A directory of the system's temporary directory a command works in, removed when the command is done with it.
 *
 * A command that is killed removes nothing. Each directory therefore has a lock beside it, `<directory>.lock`, which
 * the system releases with the process: the next command removes the directories whose lock nobody holds. A directory
 * without a lock file, such as one kept with `--keep`, is never touched.
 */
final readonly class WorkingCopy
{
    private const string PREFIX = 'phil-dev-copy-';

    /**
     * The age in seconds under which a lock nobody holds is left alone: its command may be about to take it.
     */
    private const int GRACE = 60;

    /**
     * @param resource $lock
     */
    private function __construct(public string $directory, private mixed $lock)
    {
    }

    /**
     * The path of a new copy, still to be made; the copies of the commands that were killed are removed.
     */
    public static function reserve(): self
    {
        $directory = sys_get_temp_dir().'/'.self::PREFIX.new Randomizer()->getBytesFromString('0123456789abcdef', 12);
        // e: a server a step leaves behind must not keep the lock.
        $lock = fopen($directory.'.lock', 'c+e');

        if (false === $lock) {
            throw new RuntimeException(\sprintf('Cannot create %s.lock.', $directory));
        }

        flock($lock, \LOCK_EX);
        // The date of the lock just created is the present, on the clock of the file system the other locks are dated by.
        self::removeAbandoned((int) filemtime($directory.'.lock'));

        return new self($directory, $lock);
    }

    public function remove(): void
    {
        if (is_dir($this->directory)) {
            Files::removeDirectory($this->directory);
        }

        $this->keep();
    }

    /**
     * Leaves the copy to the user, who removes it.
     */
    public function keep(): void
    {
        unlink($this->directory.'.lock');
        fclose($this->lock);
    }

    private static function removeAbandoned(int $now): void
    {
        $files = glob(sys_get_temp_dir().'/'.self::PREFIX.'*.lock');

        foreach (false === $files ? [] : $files as $file) {
            $directory = substr($file, 0, -\strlen('.lock'));
            // Another command may remove the same copy at the same time.
            $changed = @filemtime($file);

            if (false === $changed || $changed > $now - self::GRACE || is_link($directory) || false === ($lock = @fopen($file, 'r'))) {
                continue;
            }

            if (flock($lock, \LOCK_EX | \LOCK_NB)) {
                new self($directory, $lock)->remove();
            }
        }
    }
}
