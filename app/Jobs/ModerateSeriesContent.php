<?php

namespace App\Jobs;

// Compatibility for payloads already in the queue before the switch to ProcessSeries.
final class ModerateSeriesContent extends ProcessSeries
{
    public bool $upload = false;
}
