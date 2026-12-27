<?php
declare(strict_types=1);

namespace Yireo\CleanModules\Module;

use Magento\Framework\App\DeploymentConfig\CommentParser;
use Magento\Framework\App\DeploymentConfig\FileReader;
use Magento\Framework\App\DeploymentConfig\Writer\PhpFormatter;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Config\File\ConfigFilePool;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Phrase;
use UnexpectedValueException;

class ConfigFile
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly ConfigFilePool $filePool,
        private readonly FileReader $reader,
        private readonly PhpFormatter $formatter,
        private readonly CommentParser $comments
    ) {
    }

    /** @return array<string, mixed> */
    public function load(): array
    {
        $directory = $this->filesystem->getDirectoryRead(DirectoryList::CONFIG);
        $this->invalidate($directory->getAbsolutePath($this->getFilename()));
        /** @var mixed $data FileReader returns the PHP file's value without validating its type. */
        $data = $this->reader->load(ConfigFilePool::APP_CONFIG);
        if (!is_array($data)) {
            throw new UnexpectedValueException('Invalid app/etc/config.php');
        }

        return $data;
    }

    public function getContents(): string
    {
        return $this->filesystem->getDirectoryRead(DirectoryList::CONFIG)->readFile($this->getFilename());
    }

    /**
     * @param string[] $missingModules
     * @throws FileSystemException
     * @throws UnexpectedValueException
     */
    public function save(array $missingModules, bool $remove, string $original): string
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::CONFIG);
        $filename = $this->getFilename();
        $path = $directory->getAbsolutePath($filename);
        $this->assertUnchanged($path, $original);
        $handle = $directory->openFile($filename, 'r+');

        try {
            if (!$handle->lock()) {
                throw new FileSystemException(new Phrase('Could not lock app/etc/config.php'));
            }
            $this->assertUnchanged($path, $original);
            $data = $this->load();
            $modules = $data['modules'] ?? null;
            if (!is_array($modules)) {
                throw new UnexpectedValueException('No valid "modules" section found in app/etc/config.php');
            }
            foreach ($missingModules as $name) {
                if ($remove) {
                    unset($modules[$name]);
                } else {
                    $modules[$name] = 0;
                }
            }
            $data['modules'] = $modules;
            $contents = $this->formatter->format($data, $this->comments->execute($filename));

            return $this->replace($directory, $filename, $original, $contents);
        } finally {
            $handle->close();
        }
    }

    private function getFilename(): string
    {
        return $this->filePool->getPath(ConfigFilePool::APP_CONFIG);
    }

    private function assertUnchanged(string $path, string $original): void
    {
        clearstatcache(true, $path);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Magento's file driver cannot check for symlinks.
        if (is_link($path)) {
            throw new UnexpectedValueException('Refusing to replace a symlinked app/etc/config.php');
        }
        if ($this->getContents() !== $original) {
            throw new UnexpectedValueException('app/etc/config.php changed; run the command again');
        }
    }

    private function replace(
        WriteInterface $directory,
        string $filename,
        string $original,
        string $contents
    ): string {
        $suffix = date('YmdHis') . '-' . bin2hex(random_bytes(8));
        $staged = $filename . '.tmp-' . $suffix;
        $backup = $filename . '.bak-' . $suffix;
        $path = $directory->getAbsolutePath($filename);
        $backupPath = $directory->getAbsolutePath($backup);
        $metadata = $directory->stat($filename);

        try {
            $this->writeNewFile($directory, $staged, $contents, $metadata['mode'] & 0777);
            $stagedMetadata = $directory->stat($staged);
            if ($stagedMetadata['uid'] !== $metadata['uid'] || $stagedMetadata['gid'] !== $metadata['gid']) {
                throw new UnexpectedValueException('Refusing to change the owner or group of app/etc/config.php');
            }
            $this->assertUnchanged($path, $original);
            $this->writeNewFile($directory, $backup, $original, 0600);
            try {
                $this->assertUnchanged($path, $original);
                if (!$directory->renameFile($staged, $filename)) {
                    throw new FileSystemException(new Phrase('Could not replace app/etc/config.php'));
                }
            } catch (FileSystemException | UnexpectedValueException $exception) {
                throw new FileSystemException(new Phrase('%1. Backup: %2', [$exception->getMessage(), $backupPath]));
            }
        } finally {
            if ($directory->isExist($staged)) {
                $directory->delete($staged);
            }
        }
        $this->invalidate($path);

        return $backupPath;
    }

    private function writeNewFile(WriteInterface $directory, string $file, string $bytes, int $mode): void
    {
        $handle = $directory->openFile($file, 'x');
        try {
            try {
                if (!$directory->changePermissions($file, $mode)
                    || $handle->write($bytes) !== strlen($bytes)
                    || !$handle->flush()
                ) {
                    throw new FileSystemException(new Phrase('Could not write %1', [$file]));
                }
            } finally {
                $handle->close();
            }
        } catch (FileSystemException $exception) {
            $directory->delete($file);
            throw $exception;
        }
    }

    private function invalidate(string $path): void
    {
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }
}
