<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\View\Dashboard\Plot;
use PHPUnit\Framework\TestCase;

/**
 * A chart may leave a day out, but it may not make one up: whatever the
 * mirror holds no reading for has to stay visibly empty.
 */
class PlotTest extends TestCase
{
    public function test_a_day_without_a_reading_is_a_gap_in_every_shape(): void
    {
        $plot = new Plot(4, 0, 10);
        $readings = [5.0, null, 8.0, 9.0];

        // Slots of 25 per cent, read in their middle, heights from the top.
        $this->assertSame('M12.5 50h0M62.5 20h0L87.5 10', $plot->line($readings));
        $this->assertSame('M12.5 50h0M62.5 20h0M87.5 10h0', $plot->dots($readings));
        $this->assertSame('M12.5 100V50M62.5 100V20M87.5 100V10', $plot->bars($readings));
        $this->assertSame('M12.5 50L12.5 100ZM62.5 20L87.5 10L87.5 100L62.5 100Z', $plot->area($readings, 0.0));
    }

    public function test_a_value_beyond_the_field_stays_at_its_edge(): void
    {
        $plot = new Plot(1, 0, 10);

        $this->assertSame([0.0, 100.0], [$plot->y(25), $plot->y(-3)]);
    }
}
