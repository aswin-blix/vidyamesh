<?php

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;
use Throwable;

/**
 * One browser tab on one address, or the mobile app. Keeps its own cookies (or
 * token) between requests and forgets every signed-in guard before each one,
 * so nothing carries over except what a real client would send.
 *
 * @phpstan-type Response TestResponse<\Symfony\Component\HttpFoundation\Response>
 */
class Browser
{
    /** @var array<string, string> */
    private array $cookies = [];

    private ?string $token = null;

    /** @var array<string, string> */
    private array $headers = [];

    public function __construct(private readonly TestCase $test, public string $host, private string $ip = '127.0.0.1') {}

    /**
     * @param  array<string, string>  $headers
     * @return Response
     */
    public function get(string $path, array $headers = []): TestResponse
    {
        return $this->send('GET', $path, [], $headers);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return Response
     */
    public function post(string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->send('POST', $path, $data, $headers);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return Response
     */
    public function put(string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->send('PUT', $path, $data, $headers);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return Response
     */
    public function delete(string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->send('DELETE', $path, $data, $headers);
    }

    public function withToken(?string $token): self
    {
        $this->token = $token;

        return $this;
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function from(string $ip): self
    {
        $this->ip = $ip;

        return $this;
    }

    /** A second tab or a copied cookie: the same cookies, on another address. */
    public function copyTo(string $host): self
    {
        $copy = new self($this->test, $host, $this->ip);
        $copy->cookies = $this->cookies;
        $copy->token = $this->token;

        return $copy;
    }

    /** @return array<string, string> */
    public function cookies(): array
    {
        return $this->cookies;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return Response
     */
    private function send(string $method, string $path, array $data, array $headers): TestResponse
    {
        // A real server starts every request with nothing in memory. The test application is
        // reused between requests, so forget the signed-in guards and the session values
        // left from the previous request; the session itself is reloaded from its cookie.
        app('auth')->forgetGuards();
        app('session')->driver()->flush();
        $this->test->resetClient();

        $headers = array_merge(['Accept' => 'application/json'], $this->headers, $headers);

        if ($this->token !== null) {
            $headers['Authorization'] = 'Bearer '.$this->token;
        } else {
            // What a browser sends from a page on the same address.
            $headers['Referer'] = "http://{$this->host}/";
        }

        // withCredentials: the test client sends cookies on JSON requests only when asked to.
        $response = $this->test
            ->withCredentials()
            ->withCookies($this->cookies)
            ->withServerVariables(['REMOTE_ADDR' => $this->ip])
            ->json($method, "http://{$this->host}{$path}", $data, $headers);

        $this->remember($response);

        return $response;
    }

    /** @param Response $response */
    private function remember(TestResponse $response): void
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared() || $cookie->getValue() === null || $cookie->getValue() === '') {
                unset($this->cookies[$cookie->getName()]);

                continue;
            }

            $this->cookies[$cookie->getName()] = $this->decrypt($response, $cookie);
        }
    }

    /** @param Response $response */
    private function decrypt(TestResponse $response, Cookie $cookie): string
    {
        try {
            return (string) $response->getCookie($cookie->getName(), true)?->getValue();
        } catch (Throwable) {
            return (string) $cookie->getValue();
        }
    }
}
