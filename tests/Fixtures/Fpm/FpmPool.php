<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures\Fpm;

/**
 * PHP-FPM started for a test, with a single pool listening on a Unix socket, and stopped when destroyed.
 */
final class FpmPool
{
    private const float START_TIMEOUT = 5.0;

    private readonly string $directory;

    /** @var resource|null */
    private $process;

    /**
     * @param string $processManager value of pm: static, dynamic or ondemand
     */
    public function __construct(string $binary, string $processManager, int $maxChildren)
    {
        // short, as the path of a Unix socket cannot exceed about 100 characters
        $this->directory = '/tmp/bulkhead-fpm-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
        file_put_contents($this->directory . '/fpm.conf', $this->buildConfiguration($processManager, $maxChildren));

        $command = [$binary, '--nodaemonize', '--fpm-config', $this->directory . '/fpm.conf'];
        if (posix_geteuid() === 0) {
            $command[] = '--allow-to-run-as-root';
        }

        $process = proc_open($command, [1 => ['file', $this->getLogFile(), 'a'], 2 => ['file', $this->getLogFile(), 'a']], $pipes);
        if ($process === false) {
            throw new \RuntimeException('PHP-FPM cannot be started');
        }

        $this->process = $process;
        $this->waitUntilListening();
    }

    private function buildConfiguration(string $processManager, int $maxChildren): string
    {
        $user = posix_geteuid() === 0 ? "user = root\ngroup = root" : '';

        return <<<INI
            [global]
            error_log = {$this->getLogFile()}
            [test]
            {$user}
            listen = {$this->getSocketFile()}
            pm = {$processManager}
            pm.max_children = {$maxChildren}
            pm.start_servers = 1
            pm.min_spare_servers = 1
            pm.max_spare_servers = 1
            catch_workers_output = yes
            INI;
    }

    private function waitUntilListening(): void
    {
        $deadline = microtime(true) + self::START_TIMEOUT;
        while (!file_exists($this->getSocketFile())) {
            if (microtime(true) > $deadline) {
                $log = $this->readLog();
                $this->stop(); // a failed constructor does not call the destructor

                throw new \RuntimeException('PHP-FPM did not start: ' . $log);
            }

            usleep(10_000);
        }
    }

    /**
     * Sends a request to a script, without waiting for its response.
     *
     * @param array<string, string> $parameters available to the script in $_SERVER
     */
    public function send(string $script, array $parameters): FpmRequest
    {
        return new FpmRequest($this->getSocketFile(), $script, $parameters);
    }

    public function readLog(): string
    {
        return (string) file_get_contents($this->getLogFile());
    }

    private function getLogFile(): string
    {
        return $this->directory . '/fpm.log';
    }

    private function getSocketFile(): string
    {
        return $this->directory . '/fpm.sock';
    }

    public function stop(): void
    {
        if ($this->process === null) {
            return;
        }

        proc_terminate($this->process);
        proc_close($this->process);
        $this->process = null;

        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function __destruct()
    {
        $this->stop();
    }
}
