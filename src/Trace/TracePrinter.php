<?php

declare(strict_types=1);

namespace TlaPlusPhp\Trace;

use TlaPlusPhp\Exception\UnhashableStateException;
use TlaPlusPhp\Support\Set;
use TlaPlusPhp\Support\StateHasher;

/**
 * Formats linear Traces and Counterexamples into TLC-styled terminal output
 * with field-level state diffs.
 */
final class TracePrinter
{
    private const MAX_FORMAT_DEPTH = 16;

    private readonly StateHasher $hasher;

    public function __construct(?StateHasher $hasher = null)
    {
        $this->hasher = $hasher ?? new StateHasher();
    }

    public function printTrace(Trace $trace): string
    {
        $lines = [
            '',
            '=== TLA+ TRACE ===',
            sprintf('States: %d | Steps: %d', $trace->stateCount(), $trace->stepCount()),
            '',
        ];

        $this->appendTraceBody($lines, $trace);
        $lines[] = 'END OF TRACE';

        return implode("\n", $lines);
    }

    public function printCounterexample(Counterexample $counterexample): string
    {
        $lines = [
            '',
            '=== TLA+ COUNTEREXAMPLE ===',
            $counterexample->summary(),
        ];

        if ($counterexample->seed !== null) {
            $lines[] = sprintf('Seed: %d', $counterexample->seed);
        }

        if ($counterexample->exception !== null) {
            $lines[] = sprintf(
                'Exception: %s: %s',
                $counterexample->exception::class,
                $counterexample->exception->getMessage(),
            );
        }

        $lines[] = sprintf(
            'States: %d | Steps: %d',
            $counterexample->trace->stateCount(),
            $counterexample->trace->stepCount(),
        );
        $lines[] = '';

        $this->appendTraceBody($lines, $counterexample->trace);
        $lines[] = 'END OF COUNTEREXAMPLE';

        return implode("\n", $lines);
    }

    /**
     * @param list<string> $lines
     */
    private function appendTraceBody(array &$lines, Trace $trace): void
    {
        $lines[] = 'INITIAL STATE:';
        $lines[] = $this->formatValue($trace->initialState(), 2);
        $lines[] = '';

        foreach ($trace->steps() as $index => $step) {
            $lines[] = sprintf('STEP %d: %s', $index + 1, $step->formatActionLabel());

            if ($step->failed) {
                $lines[] = '  RESULT: [THREW]';
                $lines[] = '';
                continue;
            }

            foreach ($this->computeDiff($step->fromState, $step->toState) as $diffLine) {
                $lines[] = '  ' . $diffLine;
            }

            $lines[] = '  STATE:';
            $lines[] = $this->formatValue($step->toState, 4);
            $lines[] = '';
        }
    }

    /**
     * @return list<string>
     */
    private function computeDiff(mixed $from, mixed $to): array
    {
        $fromMap = $this->extractFieldMap($from);
        $toMap = $this->extractFieldMap($to);

        if ($fromMap === null || $toMap === null) {
            return [];
        }

        $diffs = [];

        foreach ($toMap as $key => $newValue) {
            if (! array_key_exists($key, $fromMap)) {
                $diffs[] = sprintf('+ %s: %s', (string) $key, $this->formatInline($newValue));
                continue;
            }

            $oldValue = $fromMap[$key];

            try {
                $changed = $this->hasher->hash($oldValue) !== $this->hasher->hash($newValue);
            } catch (UnhashableStateException) {
                $changed = $oldValue !== $newValue;
            }

            if ($changed) {
                $diffs[] = sprintf('~ %s: %s -> %s', (string) $key, $this->formatInline($oldValue), $this->formatInline($newValue));
            }
        }

        foreach ($fromMap as $key => $oldValue) {
            if (! array_key_exists($key, $toMap)) {
                $diffs[] = sprintf('- %s: %s', (string) $key, $this->formatInline($oldValue));
            }
        }

        return $diffs;
    }

    /**
     * @return array<int|string, mixed>|null
     */
    private function extractFieldMap(mixed $state): ?array
    {
        if (is_array($state)) {
            return $state;
        }

        if (! is_object($state) || $state instanceof Set || $state instanceof \UnitEnum || $state instanceof \DateTimeInterface) {
            return null;
        }

        if (method_exists($state, 'toArray')) {
            $method = new \ReflectionMethod($state, 'toArray');
            if (! $method->isStatic() && $method->isPublic() && $method->getNumberOfRequiredParameters() === 0) {
                $raw = $method->invoke($state);

                return is_array($raw) ? $raw : null;
            }
        }

        $fields = [];
        for ($rc = new \ReflectionObject($state); $rc !== false; $rc = $rc->getParentClass()) {
            foreach ($rc->getProperties() as $property) {
                if ($property->isStatic() || ! $property->isInitialized($state)) {
                    continue;
                }

                $name = $property->getName();
                if (! array_key_exists($name, $fields)) {
                    $fields[$name] = $property->getValue($state);
                    continue;
                }

                if ($property->isPrivate()) {
                    $qualified = $property->getDeclaringClass()->getName() . '::' . $name;
                    if (! array_key_exists($qualified, $fields)) {
                        $fields[$qualified] = $property->getValue($state);
                    }
                }
            }
        }

        return $fields;
    }

    private function formatInline(mixed $value, int $depth = 0): string
    {
        if ($depth >= self::MAX_FORMAT_DEPTH) {
            return '...';
        }

        if ($value instanceof \UnitEnum) {
            return (new \ReflectionClass($value))->getShortName() . '::' . $value->name;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d\TH:i:s.uP');
        }

        if ($value instanceof Set) {
            $items = array_map(fn(mixed $el): string => $this->formatInline($el, $depth + 1), $value->toArray());

            return '{' . implode(', ', $items) . '}';
        }

        if (is_array($value)) {
            $isList = array_is_list($value);
            $parts = [];
            foreach ($value as $k => $v) {
                $formattedValue = $this->formatInline($v, $depth + 1);
                if ($isList) {
                    $parts[] = $formattedValue;
                } else {
                    $keyRepr = is_int($k) ? (string) $k : var_export($k, true);
                    $parts[] = $keyRepr . ' => ' . $formattedValue;
                }
            }

            return '[' . implode(', ', $parts) . ']';
        }

        if (is_object($value)) {
            return $value::class;
        }

        return var_export($value, true);
    }

    private function formatValue(mixed $value, int $indent, int $depth = 0): string
    {
        $pad = str_repeat(' ', $indent);

        if ($depth >= self::MAX_FORMAT_DEPTH) {
            return $pad . '...';
        }

        if ($value instanceof Set) {
            $items = array_map(fn(mixed $el): string => $this->formatInline($el, $depth + 1), $value->toArray());

            return $pad . '{' . implode(', ', $items) . '}';
        }

        if ($value instanceof \UnitEnum || $value instanceof \DateTimeInterface || (! is_array($value) && ! is_object($value))) {
            return $pad . $this->formatInline($value, $depth);
        }

        if (is_array($value)) {
            if ($value === []) {
                return $pad . '[]';
            }

            $inner = str_repeat(' ', $indent + 2);
            $lines = [$pad . '['];
            foreach ($value as $key => $item) {
                $keyRepr = is_int($key) ? (string) $key : var_export($key, true);
                $lines[] = $inner . $keyRepr . ' => ' . ltrim($this->formatValue($item, $indent + 2, $depth + 1));
            }
            $lines[] = $pad . ']';

            return implode("\n", $lines);
        }

        $fields = $this->extractFieldMap($value) ?? [];
        $inner = str_repeat(' ', $indent + 2);
        $lines = [$pad . $value::class . ' {'];
        foreach ($fields as $name => $fieldValue) {
            $lines[] = $inner . '$' . (string) $name . ' = ' . ltrim($this->formatValue($fieldValue, $indent + 2, $depth + 1));
        }
        $lines[] = $pad . '}';

        return implode("\n", $lines);
    }
}
