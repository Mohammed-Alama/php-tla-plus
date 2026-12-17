<?php

declare(strict_types=1);

namespace TlaPlusPhp\Trace;

use TlaPlusPhp\Support\Set;

/**
 * Immutable record of a single labeled transition step in a Trace.
 */
final readonly class Step
{
    private const MAX_FORMAT_DEPTH = 16;

    /** @var list<mixed> */
    public array $arguments;

    /**
     * @param array<int|string, mixed> $arguments
     */
    public function __construct(
        public string $actionName,
        array $arguments,
        public mixed $fromState,
        public mixed $toState,
        public bool $failed = false,
    ) {
        $this->arguments = array_values($arguments);
    }

    public function formatActionLabel(): string
    {
        if ($this->arguments === []) {
            return $this->actionName;
        }

        $formatted = array_map(
            static fn(mixed $arg): string => self::formatArgument($arg),
            $this->arguments,
        );

        return sprintf('%s(%s)', $this->actionName, implode(', ', $formatted));
    }

    private static function formatArgument(mixed $value, int $depth = 0): string
    {
        if ($depth >= self::MAX_FORMAT_DEPTH) {
            return '...';
        }

        if ($value instanceof \UnitEnum) {
            $short = (new \ReflectionClass($value))->getShortName();

            return $short . '::' . $value->name;
        }

        if ($value instanceof Set) {
            $items = array_map(
                static fn(mixed $el): string => self::formatArgument($el, $depth + 1),
                $value->toArray(),
            );

            return '{' . implode(', ', $items) . '}';
        }

        if (is_array($value)) {
            $isList = array_is_list($value);
            $items = [];
            foreach ($value as $k => $v) {
                $formattedValue = self::formatArgument($v, $depth + 1);
                if ($isList) {
                    $items[] = $formattedValue;
                } else {
                    $keyRepr = is_int($k) ? (string) $k : var_export($k, true);
                    $items[] = $keyRepr . ' => ' . $formattedValue;
                }
            }

            return '[' . implode(', ', $items) . ']';
        }

        if (is_object($value)) {
            return (new \ReflectionClass($value))->getShortName();
        }

        return var_export($value, true);
    }
}
