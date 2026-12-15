<?php

declare(strict_types=1);

namespace Application\Http\Client\GoogleAnalyticsClient;

use Application\Http\Client\Foundation\PsrFactories;
use Application\Http\Client\GoogleAnalyticsClient\Exceptions\GoogleAnalyticsRequestFailedException;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\RunReportRequest;
use Application\Http\Client\GoogleAnalyticsClient\RunReport\RunReportResponse;
use Google\Auth\FetchAuthTokenInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

class GoogleAnalyticsClient implements GoogleAnalyticsClientInterface
{
    public function __construct(
        private readonly string $propertyIdentifier,
        private readonly FetchAuthTokenInterface $credentials,
        private readonly ClientInterface $client,
        private readonly PsrFactories $psrFactories,
    ) {
        if (! preg_match('/^[0-9]+$/D', $propertyIdentifier)) {
            throw new GoogleAnalyticsRequestFailedException('Analytics property must be configured.');
        }
    }

    public function runReport(RunReportRequest $request): RunReportResponse
    {
        $httpRequest = $request->toPsrRequest($this->baseRequest(), $this->psrFactories->getStreamFactory());

        return new RunReportResponse($this->send($httpRequest), $request);
    }

    public function assertCompatible(RunReportRequest $request): void
    {
        // Real property metadata, never properties/0 or a hard-coded registration claim.
        $base = $this->baseRequest();
        $metadata = $this->json($this->send($base->withUri($base->getUri()->withPath($base->getUri()->getPath() . '/metadata'))));
        $report = $request->toPsrRequest($base, $this->psrFactories->getStreamFactory());
        $payload = $this->jsonBody((string) $report->getBody());
        $dimensions = $request->dimensions();
        $filter = $payload['dimensionFilter'] ?? [];
        if (is_array($filter)) {
            array_walk_recursive($filter, static function (mixed $value, string|int $key) use (&$dimensions): void {
                if ($key === 'fieldName' && is_string($value)) {
                    $dimensions[] = $value;
                }
            });
        }
        foreach (['dimensions' => $dimensions, 'metrics' => $request->metrics()] as $type => $names) {
            if (! is_array($metadata[$type] ?? null) || ! array_is_list($metadata[$type])) {
                throw new GoogleAnalyticsRequestFailedException('Invalid Analytics property metadata.');
            }
            $available = [];
            foreach ($metadata[$type] as $field) {
                if (is_array($field) && is_string($field['apiName'] ?? null)) {
                    $available[] = $field['apiName'];
                }
            }
            if (array_diff($names, $available) !== []) {
                throw new GoogleAnalyticsRequestFailedException('Analytics fields are not registered.');
            }
        }
        $body = array_intersect_key($payload, array_flip(['dimensions', 'metrics', 'dimensionFilter']));
        $compatibilityRequest = $base->withMethod('POST')->withUri($base->getUri()->withPath($base->getUri()->getPath() . ':checkCompatibility'))
            ->withHeader('Content-Type', 'application/json')->withBody($this->psrFactories->getStreamFactory()->createStream(json_encode($body, JSON_THROW_ON_ERROR)));
        $data = $this->json($this->send($compatibilityRequest));
        foreach (['dimensionCompatibilities' => $request->dimensions(), 'metricCompatibilities' => $request->metrics()] as $type => $names) {
            if (! is_array($data[$type] ?? null) || ! array_is_list($data[$type])) {
                throw new GoogleAnalyticsRequestFailedException('Invalid Analytics compatibility metadata.');
            }
            $compatible = [];
            $metadataKey = $type === 'dimensionCompatibilities' ? 'dimensionMetadata' : 'metricMetadata';
            foreach ($data[$type] ?? [] as $field) {
                if (is_array($field) && ($field['compatibility'] ?? null) === 'COMPATIBLE' && is_array($field[$metadataKey] ?? null) && is_string($field[$metadataKey]['apiName'] ?? null)) {
                    $compatible[] = $field[$metadataKey]['apiName'];
                }
            }
            if (array_diff($names, $compatible) !== []) {
                throw new GoogleAnalyticsRequestFailedException('Analytics report fields are incompatible.');
            }
        }
    }

    /** @return array<string, mixed> */
    private function json(ResponseInterface $response): array
    {
        return $this->jsonBody((string) $response->getBody());
    }

    /** @return array<string, mixed> */
    private function jsonBody(string $body): array
    {
        try {
            $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            if (! is_array($data) || array_is_list($data)) {
                throw new GoogleAnalyticsRequestFailedException();
            }

            return $data;
        } catch (Throwable) {
            throw new GoogleAnalyticsRequestFailedException();
        }
    }

    private function baseRequest(): RequestInterface
    {
        return $this->psrFactories->getRequestFactory()->createRequest('GET', 'https://analyticsdata.googleapis.com/v1beta/properties/' . $this->propertyIdentifier);
    }

    private function send(RequestInterface $request): ResponseInterface
    {
        try {
            $token = $this->credentials->getLastReceivedToken();
            if ($token === null || ! is_int($token['expires_at'] ?? null) || $token['expires_at'] <= time() + 30) {
                $token = $this->credentials->fetchAuthToken(fn (RequestInterface $request): ResponseInterface => $this->client->sendRequest($request));
            }
            if (! is_string($token['access_token'] ?? null) || $token['access_token'] === '') {
                throw new GoogleAnalyticsRequestFailedException();
            }
            $response = $this->client->sendRequest($request->withHeader('Authorization', 'Bearer ' . $token['access_token']));
            if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
                throw new GoogleAnalyticsRequestFailedException();
            }

            return $response;
        } catch (Throwable) {
            // Never attach response bodies, OAuth tokens or credential paths to exceptions.
            throw new GoogleAnalyticsRequestFailedException();
        }
    }
}
