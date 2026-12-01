<?php

declare(strict_types=1);

namespace TlaPlusPhp\Trace;

/**
 * Formats and prints a clean, readable terminal output when an invariant fails,
 * styled exactly like a TLA+ Counterexample Error Trace.
 */
final class TracePrinter
{
    public function print(ExecutionTrace $trace): string
    {
        $lines = [];

        $lines[] = '';
        $lines[] = '╔═══════════════════════════════════════════════════════════════════╗';
        $lines[] = '║  TLA+ COUNTEREXAMPLE ERROR TRACE                                  ║';
        $lines[] = '╚═══════════════════════════════════════════════════════════════════╝';
        $lines[] = '';
        $lines[] = sprintf('  States explored: %d', $trace->stateCount());
        $lines[] = sprintf('  Steps executed:  %d', $trace->stepCount());
        $lines[] = '';

        $lines[] = '  INITIAL STATE:';
        $lines[] = $this->formatState($trace->getStates()[0]['state'] ?? null, 4);
        $lines[] = '';

        foreach ($trace->getSteps() as $index => $step) {
            $lines[] = sprintf('  STEP %d: %s', $index + 1, $step['action'] ?? 'unknown');
            $lines[] = '    FROM:';
            $lines[] = $this->formatState($step['from'], 6);
            if ($step['to'] !== null) {
                $lines[] = '    TO:';
                $lines[] = $this->formatState($step['to'], 6);
            }
            if ($step['exception'] !== null) {
                $lines[] = '    EXCEPTION: ' . get_class($step['exception']) . ': ' . $step['exception']->getMessage();
            }
            $lines[] = '';
        }

        foreach ($trace->getCycles() as $index => $cycle) {
            $lines[] = sprintf('  CYCLE DETECTED at step %d via action "%s".', $index + 1, $cycle['action']);
            $lines[] = '    STATE:';
            $lines[] = $this->formatState($cycle['state'], 6);
            $lines[] = '';
        }

        $lines[] = '  END OF TRACE';
        $lines[] = '';

        return implode("\n", $lines);
    }

    private function formatState(mixed $state, int $indent): string
    {
        $pad = str_repeat(' ', $indent);

        if ($state === null) {
            return $pad . 'null';
        }

        if (\is_scalar($state) || $state === null) {
            return $pad . var_export($state, true);
        }

        if (\is_array($state)) {
            return $pad . $this->formatArray($state, $indent);
        }

        if (is_object($state)) {
            return $pad . $this->formatObject($state, $indent);
        }

        return $pad . gettype($state);
    }

    /**
     * @param array<int|string, mixed> $array
     */
    private function formatArray(array $array, int $indent): string
    {
        if ([] === $array) {
            return str_repeat(' ', $indent) . '[]';
        }

        $pad = str_repeat(' ', $indent);
        $inner = str_repeat(' ', $indent + 2);

        $lines = [str_repeat(' ', $indent) . '['];
        foreach ($array as $key => $value) {
            $keyRepr = \is_int($key) ? (string) $key : var_export($key, true);
            $lines[] = $inner . $keyRepr . ' => ' . $this->formatValue($value, $indent + 2);
        }
        $lines[] = $pad . ']';

        return implode("\n", $lines);
    }

    private function formatObject(object $object, int $indent): string
    {
        $class = get_class($object);
        $pad = str_repeat(' ', $indent);
        $inner = str_repeat(' ', $indent + 2);

        $properties = [];

        if (method_exists($object, 'toArray')) {
            $properties = (array) $object->toArray();
        } else {
            $reflection = new \ReflectionObject($object);
            foreach ($reflection->getProperties() as $property) {
                $property->setAccessible(true);
                try {
                    $properties[$property->getName()] = $property->getValue($object);
                } catch (\ReflectionException) {
                    $properties[$property->getName()] = '<inaccessible>';
                }
            }
        }

        $lines = [$pad . $class . ' {'];
        foreach ($properties as $name => $value) {
            $lines[] = $inner . '$' . $name . ' = ' . $this->formatValue($value, $indent + 2);
        }
        $lines[] = $pad . '}';

        return implode("\n", $lines);
    }

    private function formatValue(mixed $value, int $indent): string
    {
        if (\is_array($value)) {
            return "\n" . $this->formatArray($value, $indent);
        }

        if (is_object($value)) {
            return "\n" . $this->formatObject($value, $indent);
        }

        return var_export($value, true);
    }
}
