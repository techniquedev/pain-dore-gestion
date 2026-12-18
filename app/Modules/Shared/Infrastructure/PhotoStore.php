<?php

declare(strict_types=1);

namespace App\Modules\Shared\Infrastructure;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Photos facultatives (produits, réceptions), sur le disque privé par défaut :
 * jamais servies par une URL publique, toujours par une route qui vérifie les droits.
 */
final class PhotoStore
{
    /** Règles de validation communes : 5 Mo au plus. */
    public const RULES = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    /**
     * Enregistre les fichiers, puis exécute l'Action avec leurs chemins. Si elle
     * échoue, les fichiers sont effacés : pas de photo sans ligne en base.
     *
     * @template T
     *
     * @param  array<array-key, UploadedFile|null>  $files
     * @param  Closure(array<array-key, string>): T  $action
     * @return T
     */
    public function with(string $folder, array $files, Closure $action): mixed
    {
        $paths = [];
        try {
            foreach (array_filter($files) as $key => $file) {
                $path = $file->store($folder);
                $paths[$key] = is_string($path) ? $path : throw new RuntimeException('Photo non enregistrée.');
            }

            return $action($paths);
        } catch (Throwable $e) {
            Storage::delete(array_values($paths));

            throw $e;
        }
    }

    public function delete(string $path): void
    {
        Storage::delete($path);
    }

    public function response(?string $path): StreamedResponse
    {
        abort_if($path === null || ! Storage::exists($path), 404);

        return Storage::response($path, headers: ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }
}
