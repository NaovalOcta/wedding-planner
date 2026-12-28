<?php

namespace App\Jobs;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

class CleanUpDeletedAccountProfilePhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 30;

    /** @var list<int> */
    public array $backoff = [30, 120, 300];

    public function __construct(public string $path, public ?string $fingerprint)
    {
        $this->beforeCommit();
    }

    /**
     * Only generated, direct children of the public profile directory qualify.
     */
    public static function fingerprint(string $path): ?string
    {
        $driver = config('filesystems.disks.public.driver');

        if (! in_array($driver, ['local', 's3'], true)
            || preg_match('/\Aprofile-photos\/[A-Za-z0-9]{40}\.[A-Za-z0-9]+\z/D', $path) !== 1) {
            throw new UnexpectedValueException('Profile photo cleanup target is unsafe.');
        }

        if ($driver === 's3') {
            return self::objectFingerprint($path);
        }

        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        $directory = $disk->path('profile-photos');
        $file = $disk->path($path);

        if ($root === false || is_link($directory) || is_link($file)
            || (is_dir($directory) && realpath($directory) !== $root.DIRECTORY_SEPARATOR.'profile-photos')) {
            throw new UnexpectedValueException('Profile photo cleanup target is unsafe.');
        }

        if (! $disk->exists($path)) {
            return null;
        }

        if (! is_file($file) || realpath($file) !== $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path)) {
            throw new UnexpectedValueException('Profile photo cleanup target is unsafe.');
        }

        $fingerprint = hash_file('sha256', $file);

        if ($fingerprint === false) {
            throw new RuntimeException('Profile photo cleanup inspection failed.');
        }

        return $fingerprint;
    }

    /**
     * Object storage has no symlinks or directories to escape through, so the
     * generated key and its content hash are the whole identity.
     */
    private static function objectFingerprint(string $path): ?string
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            return null;
        }

        $contents = $disk->get($path);

        if ($contents === null) {
            throw new RuntimeException('Profile photo cleanup inspection failed.');
        }

        return hash('sha256', $contents);
    }

    public function handle(): void
    {
        try {
            $currentFingerprint = self::fingerprint($this->path);

            if (User::query()->where('profile_photo', $this->path)->exists()
                || ($currentFingerprint !== null && ($this->fingerprint === null || ! hash_equals($this->fingerprint, $currentFingerprint)))) {
                throw new UnexpectedValueException('Profile photo cleanup target is no longer exclusive.');
            }

            if ($currentFingerprint === null) {
                return;
            }

            if (! Storage::disk('public')->delete($this->path)) {
                throw new RuntimeException('Profile photo cleanup failed.');
            }
        } catch (UnexpectedValueException) {
            $failure = new RuntimeException('Deleted account profile photo cleanup refused [unsafe_target].');

            if ($this->job === null) {
                throw $failure;
            }

            $this->fail($failure);
        } catch (Throwable) {
            throw new RuntimeException('Deleted account profile photo cleanup could not be completed safely [temporary_failure].');
        }
    }
}
