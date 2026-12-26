<?php

declare(strict_types=1);

namespace App\View\Dashboard;

/**
 * Values to SVG paths on a field of 100 by 100. The field is stretched to
 * whatever box a chart has while its strokes keep their width (see .plot), so
 * the server draws a chart without knowing the screen it will stand on, and
 * it is there with the first paint.
 */
final readonly class Plot
{
    public function __construct(private int $slots, public float $min, public float $max) {}

    /**
     * A field that starts at zero and ends on a round figure above the
     * highest of these values.
     *
     * @param  array<int|string, float|int|null>  $values
     */
    public static function fromZero(int $slots, array $values): self
    {
        return new self($slots, 0.0, self::above(max([0, ...array_filter($values)])));
    }

    /** The next round figure at or above a value: 1, 1.2, 1.5, 2, 3, 4, 5, 6 or 8 times a power of ten. */
    public static function above(float $value): float
    {
        if ($value <= 0) {
            return 1.0;
        }
        $power = 10 ** floor(log10($value));
        foreach ([1, 1.2, 1.5, 2, 3, 4, 5, 6, 8, 10] as $step) {
            if ($value <= $step * $power) {
                return $step * $power;
            }
        }

        return 10 * $power;
    }

    /**
     * Where the field is ruled: the top and one or two even steps below it.
     *
     * @return list<float> lowest first
     */
    public function levels(): array
    {
        $lead = $this->max / 10 ** floor(log10($this->max));
        $parts = in_array(round($lead, 1), [1.2, 1.5, 3.0, 6.0], true) ? 3 : 2;

        return array_map(fn (int $part): float => $this->max * $part / $parts, range(1, $parts));
    }

    /** The middle of a slot, in per cent of the width. */
    public function x(int $slot): float
    {
        return round(($slot + 0.5) / $this->slots * 100, 3);
    }

    /** In per cent of the height, counted from the top; a value beyond the field stays at its edge. */
    public function y(float $value): float
    {
        return round(100 - $this->share($value) * 100, 2);
    }

    /** How far up the field a value reaches, 0 to 1. */
    public function share(float $value): float
    {
        return round(min(1.0, max(0.0, ($value - $this->min) / ($this->max - $this->min))), 4);
    }

    /**
     * A line through the readings. A day without one is a gap, and a reading
     * with a gap on both sides is a dot (the h0 gives its round cap a line to
     * sit on).
     *
     * @param  array<int, float|null>  $values
     */
    public function line(array $values): string
    {
        $path = '';
        $open = false;
        foreach ($values as $i => $value) {
            if ($value !== null) {
                $path .= ($open ? 'L' : 'M').$this->x($i).' '.$this->y($value).($open ? '' : 'h0');
            }
            $open = $value !== null;
        }

        return $path;
    }

    /**
     * The surface between two courses, or between one and a level.
     *
     * @param  array<int, float|null>  $values
     * @param  array<int, float|null>|float  $base
     */
    public function area(array $values, array|float $base): string
    {
        $from = fn (int $i): ?float => is_array($base) ? $base[$i] : $base;
        $path = '';
        $run = [];
        foreach ([...array_keys($values), null] as $i) {
            if ($i !== null && $values[$i] !== null && $from($i) !== null) {
                $run[] = $i;

                continue;
            }
            if ($run !== []) {
                $path .= 'M'.implode('L', array_map(fn (int $k): string => $this->x($k).' '.$this->y($values[$k]), $run))
                    .'L'.implode('L', array_map(fn (int $k): string => $this->x($k).' '.$this->y($from($k)), array_reverse($run))).'Z';
                $run = [];
            }
        }

        return $path;
    }

    /**
     * One bar per value above zero, standing on the floor of the field.
     *
     * @param  array<int, float|int|null>  $values
     */
    public function bars(array $values): string
    {
        $path = '';
        foreach ($values as $i => $value) {
            if ($value > 0) {
                $path .= 'M'.$this->x($i).' 100V'.$this->y($value);
            }
        }

        return $path;
    }

    /**
     * One dot per reading: a line of no length under a round cap.
     *
     * @param  array<int, float|null>  $values
     */
    public function dots(array $values): string
    {
        $path = '';
        foreach ($values as $i => $value) {
            if ($value !== null) {
                $path .= 'M'.$this->x($i).' '.$this->y($value).'h0';
            }
        }

        return $path;
    }
}
