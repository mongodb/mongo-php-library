<?php

declare(strict_types=1);

namespace MongoDB\Tests\SpecTests\InitialDnsSeedlistDiscovery;

use MongoDB\Driver\Monitoring\SDAMSubscriber;
use MongoDB\Driver\Monitoring\ServerChangedEvent;
use MongoDB\Driver\Monitoring\ServerClosedEvent;
use MongoDB\Driver\Monitoring\ServerHeartbeatFailedEvent;
use MongoDB\Driver\Monitoring\ServerHeartbeatStartedEvent;
use MongoDB\Driver\Monitoring\ServerHeartbeatSucceededEvent;
use MongoDB\Driver\Monitoring\ServerOpeningEvent;
use MongoDB\Driver\Monitoring\TopologyChangedEvent;
use MongoDB\Driver\Monitoring\TopologyClosedEvent;
use MongoDB\Driver\Monitoring\TopologyOpeningEvent;

use function strtolower;

/** Collects the initial seeds of the topology. */
final class SeedCollector implements SDAMSubscriber
{
    /** @var array<string, true> */
    public array $seeds = [];

    private bool $heartbeatStarted = false;

    public function topologyOpening(TopologyOpeningEvent $event): void
    {
    }

    public function topologyChanged(TopologyChangedEvent $event): void
    {
    }

    public function topologyClosed(TopologyClosedEvent $event): void
    {
    }

    public function serverOpening(ServerOpeningEvent $event): void
    {
        /* Seeds are opened before monitoring starts. Servers discovered from a
         * hello response are opened after the first heartbeat. */
        if ($this->heartbeatStarted) {
            return;
        }

        $this->seeds[strtolower($event->getHost()) . ':' . $event->getPort()] = true;
    }

    public function serverClosed(ServerClosedEvent $event): void
    {
    }

    public function serverChanged(ServerChangedEvent $event): void
    {
    }

    public function serverHeartbeatFailed(ServerHeartbeatFailedEvent $event): void
    {
    }

    public function serverHeartbeatStarted(ServerHeartbeatStartedEvent $event): void
    {
        $this->heartbeatStarted = true;
    }

    public function serverHeartbeatSucceeded(ServerHeartbeatSucceededEvent $event): void
    {
    }
}
