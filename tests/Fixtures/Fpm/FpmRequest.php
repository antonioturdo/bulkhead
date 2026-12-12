<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Tests\Fixtures\Fpm;

/**
 * Request to PHP-FPM, as a web server sends it through the FastCGI protocol.
 *
 * The response is read line by line while the script runs, so that a test can wait for what the script reports before
 * going on, instead of relying on timings.
 */
final class FpmRequest
{
    private const int VERSION = 1;
    private const int REQUEST_ID = 1;
    private const int TYPE_BEGIN_REQUEST = 1;
    private const int TYPE_END_REQUEST = 3;
    private const int TYPE_PARAMS = 4;
    private const int TYPE_STDIN = 5;
    private const int TYPE_STDOUT = 6;
    private const int ROLE_RESPONDER = 1;
    private const int READ_TIMEOUT = 10;

    /** @var resource */
    private $connection;

    private string $output = '';

    private bool $isHeaderSkipped = false;

    private bool $isEnded = false;

    /**
     * @param array<string, string> $parameters
     */
    public function __construct(string $socketFile, string $script, array $parameters)
    {
        $connection = stream_socket_client('unix://' . $socketFile, $errorCode, $errorMessage, self::READ_TIMEOUT);
        if ($connection === false) {
            throw new \RuntimeException('Cannot connect to PHP-FPM: ' . $errorMessage);
        }

        $this->connection = $connection;
        stream_set_timeout($connection, self::READ_TIMEOUT);

        $encodedParameters = '';
        foreach ($parameters + ['SCRIPT_FILENAME' => $script, 'REQUEST_METHOD' => 'GET'] as $name => $value) {
            // lengths over 127 bytes, as those of long paths, take 4 bytes: they are all encoded so
            $encodedParameters .= pack('NN', \strlen($name) | 0x80000000, \strlen($value) | 0x80000000) . $name . $value;
        }

        fwrite($connection, $this->buildRecord(self::TYPE_BEGIN_REQUEST, pack('nCx5', self::ROLE_RESPONDER, 0))
            . $this->buildRecord(self::TYPE_PARAMS, $encodedParameters)
            . $this->buildRecord(self::TYPE_PARAMS, '')
            . $this->buildRecord(self::TYPE_STDIN, ''));
    }

    private function buildRecord(int $type, string $content): string
    {
        return pack('CCnnCC', self::VERSION, $type, self::REQUEST_ID, \strlen($content), 0, 0) . $content;
    }

    /**
     * Waits for the next line printed by the script.
     */
    public function readLine(): string
    {
        while (true) {
            if (!$this->isHeaderSkipped && ($headerEnd = strpos($this->output, "\r\n\r\n")) !== false) {
                $this->output = substr($this->output, $headerEnd + 4);
                $this->isHeaderSkipped = true;
            }

            if ($this->isHeaderSkipped && ($lineEnd = strpos($this->output, "\n")) !== false) {
                $line = substr($this->output, 0, $lineEnd);
                $this->output = substr($this->output, $lineEnd + 1);

                return $line;
            }

            $this->readRecord();
        }
    }

    private function readRecord(): void
    {
        $header = unpack('Cversion/Ctype/nrequestId/nlength/Cpadding/Creserved', $this->readBytes(8));
        \assert($header !== false);
        $content = $this->readBytes($header['length']);
        $this->readBytes($header['padding']);

        if ($header['type'] === self::TYPE_STDOUT) {
            $this->output .= $content;
        }

        $this->isEnded = $header['type'] === self::TYPE_END_REQUEST;
    }

    private function readBytes(int $length): string
    {
        $bytes = '';
        while (($missingBytes = $length - \strlen($bytes)) > 0) {
            $chunk = fread($this->connection, $missingBytes);
            if ($chunk === false || $chunk === '') {
                throw new \RuntimeException('The response of PHP-FPM ended, or timed out, after: ' . $this->output);
            }

            $bytes .= $chunk;
        }

        return $bytes;
    }

    /**
     * Waits for the end of the request, shutdown functions included, and returns the output not read yet.
     */
    public function readUntilEnd(): string
    {
        while (!$this->isEnded) {
            $this->readRecord();
        }

        return $this->output;
    }
}
