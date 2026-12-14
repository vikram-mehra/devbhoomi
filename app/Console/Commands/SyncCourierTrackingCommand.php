<?php

namespace App\Console\Commands;

use App\Enums\ShipmentStatus;
use App\Models\Shipment;
use App\Services\Courier\CourierManager;
use Illuminate\Console\Command;

class SyncCourierTrackingCommand extends Command
{
    protected $signature = 'courier:sync-tracking
        {--courier= : Partner key, e.g. shadowfax. Default: all enabled except Delhivery}
        {--force : Ignore the last-update window}';

    protected $description = 'Poll courier APIs for in-transit shipments (used when webhooks are not configured)';

    public function handle(CourierManager $manager): int
    {
        $drivers = $manager->availableDrivers();
        unset($drivers['delhivery']);

        $only = strtolower(trim((string) $this->option('courier')));
        if ($only !== '') {
            if ($only === 'delhivery') {
                $this->warn('Use delhivery:sync-tracking for Delhivery.');

                return self::SUCCESS;
            }
            if (! isset($drivers[$only])) {
                $this->error('Courier ['.$only.'] is not enabled.');

                return self::FAILURE;
            }
            $drivers = [$only => $drivers[$only]];
        }

        if ($drivers === []) {
            $this->info('No enabled couriers to poll.');

            return self::SUCCESS;
        }

        $query = Shipment::query()
            ->with('order')
            ->whereIn('courier_partner', array_keys($drivers))
            ->where(function ($q) {
                $q->whereNotNull('awb')->where('awb', '!=', '')
                    ->orWhere(function ($inner) {
                        $inner->whereNotNull('tracking_number')->where('tracking_number', '!=', '');
                    });
            })
            ->whereNotIn('status', [
                ShipmentStatus::DELIVERED,
                ShipmentStatus::CANCELLED,
                ShipmentStatus::RTO,
                ShipmentStatus::FAILED,
            ]);

        if (! $this->option('force')) {
            $query->where(function ($q) {
                $q->whereNull('updated_at')
                    ->orWhere('updated_at', '<=', now()->subHours(2));
            });
        }

        $shipments = $query->orderBy('updated_at')->limit(40)->get();
        $updated = 0;

        foreach ($shipments as $shipment) {
            try {
                $result = $manager->trackShipment($shipment);
            } catch (\Throwable $e) {
                $this->warn('Order '.optional($shipment->order)->order_number.': '.$e->getMessage());
                continue;
            }

            if ($result->success) {
                $updated++;
            }
        }

        $this->info('Checked '.$shipments->count().' shipment(s); updated '.$updated.'.');

        return self::SUCCESS;
    }
}
