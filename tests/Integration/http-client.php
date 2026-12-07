<?php

/**
 * Tiny cookie-aware HTTP client for the connector scenarios (#175).
 */
class ItHttpClient
{
    /** @var string */
    private $baseUrl;

    /** @var string */
    private $cookieFile;

    /** @var int */
    private $status = 0;

    /** @var string */
    private $body = '';

    /**
     * @param string $baseUrl e.g. http://127.0.0.1:8080
     * @param string $cookieFile Path used as the curl cookie jar
     */
    public function __construct($baseUrl, $cookieFile)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = $cookieFile;
        if (is_file($cookieFile)) {
            unlink($cookieFile);
        }
    }

    /**
     * @return int HTTP status of the last response
     */
    public function status()
    {
        return $this->status;
    }

    /**
     * @return string Raw body of the last response
     */
    public function body()
    {
        return $this->body;
    }

    /**
     * @return array<string,mixed>|null Decoded JSON body, null when it is not a JSON object
     */
    public function json()
    {
        if ($this->body === '') {
            return null;
        }

        $decoded = json_decode($this->body, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param string $path
     * @param array<string,mixed> $fields
     * @param array<string,string> $headers
     * @return $this
     */
    public function post($path, array $fields = array(), array $headers = array())
    {
        return $this->request($path, $fields, $headers);
    }

    /**
     * @param string $path
     * @param array<string,string> $headers
     * @return $this
     */
    public function get($path, array $headers = array())
    {
        return $this->request($path, null, $headers);
    }

    /**
     * @param string $path
     * @param array<string,mixed>|null $fields
     * @param array<string,string> $headers
     * @return $this
     */
    private function request($path, $fields, array $headers)
    {
        $handle = curl_init($this->baseUrl . $path);
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_COOKIEJAR, $this->cookieFile);
        curl_setopt($handle, CURLOPT_COOKIEFILE, $this->cookieFile);
        curl_setopt($handle, CURLOPT_TIMEOUT, 60);
        curl_setopt($handle, CURLOPT_FOLLOWLOCATION, false);

        if ($fields !== null) {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, http_build_query($fields));
        }

        $headerLines = array();
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }
        if ($headerLines !== array()) {
            curl_setopt($handle, CURLOPT_HTTPHEADER, $headerLines);
        }

        $body = curl_exec($handle);
        if ($body === false) {
            $error = curl_error($handle);
            curl_close($handle);
            it_abort('HTTP request to ' . $path . ' failed: ' . $error);
        }

        $this->status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);
        $this->body = (string) $body;

        return $this;
    }
}
