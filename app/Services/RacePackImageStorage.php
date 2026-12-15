<?php

namespace App\Services;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RacePackImageStorage
{
    private const DIRECTORY = 'event-racepack-images';

    public function store(array $uploads): array
    {
        return $this->write($uploads, fn (UploadedFile $upload) => $upload->store(self::DIRECTORY, 'public'));
    }

    public function copy(array $sources): array
    {
        return $this->write($sources, function (string $source): string|false {
            $path = self::DIRECTORY.'/'.Str::uuid().'.'.pathinfo($source, PATHINFO_EXTENSION);

            return Storage::disk('public')->copy($source, $path) ? $path : false;
        });
    }

    public function delete(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk('public')->delete($paths);
        }
    }

    private function write(array $items, Closure $write): array
    {
        $paths = [];
        try {
            foreach ($items as $item) {
                $path = $write($item);
                if ($path === false) {
                    throw new RuntimeException('Gambar race pack tidak dapat disimpan.');
                }
                $paths[] = $path;
            }
        } catch (Throwable $exception) {
            $this->delete($paths);

            throw $exception;
        }

        return $paths;
    }
}
