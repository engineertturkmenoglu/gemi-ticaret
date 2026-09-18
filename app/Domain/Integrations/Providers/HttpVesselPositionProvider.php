<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Providers;

use App\Domain\Integrations\Contracts\VesselPositionProvider;
use App\Domain\Integrations\DTOs\VesselPosition;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Any AIS vendor that answers a URL with JSON. The URL template (`{imo}`, `{mmsi}`), the auth header and the
 * field map all come from configuration, so adding a vendor is configuration rather than code — and this
 * system never pretends to be one vendor's client.
 *
 * A vessel with no IMO and no MMSI is not asked about: there is nothing to ask with.
 */
final readonly class HttpVesselPositionProvider implements VesselPositionProvider
{
    /**
     * @param  array<string, string>  $fields  our field => dot path in the provider's JSON
     * @param  array<string, string>  $headers
     */
    public function __construct(
        private Http $http,
        private string $urlTemplate,
        private array $fields,
        private array $headers = [],
        private int $timeout = 20,
        private int $attempts = 2,
    ) {}

    public function positionFor(Vessel $vessel): ?VesselPosition
    {
        if (! $this->isConfigured()) {
            throw IntegrationUnavailable::notConfigured($this->name());
        }
        $imo = trim((string) $vessel->imo_number);
        $mmsi = trim((string) $vessel->mmsi);
        if ($imo === '' && $mmsi === '') {
            return null;
        }

        $url = str_replace(['{imo}', '{mmsi}'], [rawurlencode($imo), rawurlencode($mmsi)], $this->urlTemplate);

        try {
            $response = $this->http->withHeaders($this->headers)->timeout($this->timeout)
                ->retry($this->attempts, 500, throw: false)->get($url);
        } catch (Throwable $e) {
            throw IntegrationUnavailable::transport($e->getMessage());
        }

        if ($response->status() === 404) {
            return null;
        }
        if ($response->failed()) {
            throw IntegrationUnavailable::transport('HTTP '.$response->status());
        }

        $body = $response->json();
        if (! is_array($body)) {
            throw IntegrationUnavailable::unreadable($this->name());
        }

        $latitude = $this->float($body, 'latitude');
        $longitude = $this->float($body, 'longitude');
        $reportedAt = $this->time($body, 'reported_at');
        if ($latitude === null || $longitude === null || $reportedAt === null) {
            // A position without coordinates and a time is not a position.
            return null;
        }

        $position = new VesselPosition(
            latitude: $latitude,
            longitude: $longitude,
            reportedAt: $reportedAt,
            speedKnots: $this->float($body, 'speed_knots'),
            courseDegrees: $this->float($body, 'course_degrees'),
            destination: $this->string($body, 'destination'),
            eta: $this->time($body, 'eta'),
            navigationalStatus: $this->string($body, 'navigational_status'),
        );

        return $position->isPlausible() ? $position : null;
    }

    public function name(): string
    {
        return 'ais';
    }

    public function isConfigured(): bool
    {
        return trim($this->urlTemplate) !== ''
            && isset($this->fields['latitude'], $this->fields['longitude'], $this->fields['reported_at']);
    }

    /**
     * @param  array<mixed>  $body
     */
    private function value(array $body, string $field): mixed
    {
        $path = $this->fields[$field] ?? null;

        return $path === null ? null : Arr::get($body, $path);
    }

    /**
     * @param  array<mixed>  $body
     */
    private function float(array $body, string $field): ?float
    {
        $value = $this->value($body, $field);

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param  array<mixed>  $body
     */
    private function string(array $body, string $field): ?string
    {
        $value = $this->value($body, $field);
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : mb_substr($value, 0, 120);
    }

    /**
     * @param  array<mixed>  $body
     */
    private function time(array $body, string $field): ?CarbonImmutable
    {
        $value = $this->value($body, $field);
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        try {
            // Times come in as ISO strings or unix seconds; both are read as UTC and stored as UTC.
            $time = is_int($value) ? CarbonImmutable::createFromTimestampUTC($value) : CarbonImmutable::parse($value, 'UTC');
        } catch (Throwable) {
            return null;
        }

        return $time->setTimezone('UTC');
    }
}
