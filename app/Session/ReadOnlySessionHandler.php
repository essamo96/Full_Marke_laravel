<?php

namespace App\Session;

use SessionHandlerInterface;

/**
 * Drops session writes for read-only media requests.
 *
 * Laravel saves the session at the end of every request. Parallel HLS
 * segments then update the same session row, so the playhead catches the
 * buffer and the spinner appears even on a fast connection.
 */
final class ReadOnlySessionHandler implements SessionHandlerInterface
{
    public static int $skippedWrites = 0;

    public function __construct(private readonly SessionHandlerInterface $inner) {}

    public function open(string $path, string $name): bool
    {
        return $this->inner->open($path, $name);
    }

    public function close(): bool
    {
        return $this->inner->close();
    }

    public function read(string $id): string|false
    {
        return $this->inner->read($id);
    }

    public function write(string $id, string $data): bool
    {
        self::$skippedWrites++;

        return true;
    }

    public function destroy(string $id): bool
    {
        return $this->inner->destroy($id);
    }

    public function gc(int $max_lifetime): int|false
    {
        return $this->inner->gc($max_lifetime);
    }
}
