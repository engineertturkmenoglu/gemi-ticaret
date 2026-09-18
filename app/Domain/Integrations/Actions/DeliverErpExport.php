<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Actions;

use App\Domain\Integrations\Enums\ErpExportStatus;
use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Services\IntegrationLog;
use App\Models\ErpExport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * Posts a prepared batch to the accounting system, exactly as it was built. Sending again sends the **same
 * bytes with the same signature**, so a receiver that already has that export can recognise and ignore it —
 * retrying a delivery never re-exports anything.
 */
final readonly class DeliverErpExport
{
    public function __construct(
        private Http $http,
        private Filesystems $filesystems,
        private IntegrationLog $log,
    ) {}

    /**
     * @throws IntegrationUnavailable
     */
    public function __invoke(ErpExport $export, ?User $actor = null): ErpExport
    {
        $endpoint = $export->endpoint ?? trim((string) config('cargoflow.integrations.erp_endpoint', ''));
        if ($endpoint === '') {
            throw IntegrationUnavailable::notConfigured('erp');
        }

        $body = (string) $this->filesystems->disk('exports')->get($export->storage_path);
        $startedAt = hrtime(true);

        try {
            $response = $this->http
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Cargoflow-Export' => $export->ulid,
                    'X-Cargoflow-Signature' => $export->signature,
                    'X-Cargoflow-Checksum' => $export->checksum,
                ])
                ->timeout(30)->withBody($body, 'application/json')->post($endpoint);
        } catch (Throwable $e) {
            return $this->failed($export, IntegrationUnavailable::transport($e->getMessage()), $startedAt, $actor);
        }

        if ($response->failed()) {
            return $this->failed($export, IntegrationUnavailable::transport('HTTP '.$response->status()), $startedAt, $actor);
        }

        $export->forceFill([
            'status' => ErpExportStatus::Delivered,
            'endpoint' => $endpoint,
            'delivery_attempts' => $export->delivery_attempts + 1,
            'delivered_at' => CarbonImmutable::now('UTC'),
            'error_detail' => null,
        ])->save();

        $this->log->record(PrepareErpExport::INTEGRATION, 'erp', 'deliver', IntegrationOutcome::Succeeded, $export->ulid,
            items: $export->item_count, latencyMs: $this->elapsed($startedAt), actor: $actor);

        return $export;
    }

    private function failed(ErpExport $export, IntegrationUnavailable $failure, float|int $startedAt, ?User $actor): ErpExport
    {
        $export->forceFill([
            'status' => ErpExportStatus::Failed,
            'delivery_attempts' => $export->delivery_attempts + 1,
            'error_detail' => mb_substr((string) $failure->detail, 0, 500),
        ])->save();

        $this->log->record(PrepareErpExport::INTEGRATION, 'erp', 'deliver', IntegrationOutcome::Failed, $export->ulid,
            items: $export->item_count, latencyMs: $this->elapsed($startedAt), failure: $failure, actor: $actor);

        throw $failure;
    }

    private function elapsed(float|int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
