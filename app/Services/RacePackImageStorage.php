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

    public function orderedPaths(array $saved, array $uploaded, array $order): array
    {
        $available = array_combine($saved, $saved);
        foreach ($uploaded as $index => $path) {
            $available['new:'.$index] = $path;
        }

        $ordered = array_replace(array_fill_keys($order, null), $available);

        return array_values(array_filter($ordered, fn (?string $path) => $path !== null));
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
