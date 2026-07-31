<?php
/**
 * TWIZA Solidarity — install journal.
 *
 * Records what THIS install attempt actually created, so a failure can undo
 * exactly that and nothing else.
 *
 * The rule this class exists to enforce (ROLLBACK_PLAN.md §4):
 *
 *   > A failed install rolls back only the changes it made itself. A structure
 *   > that already existed before the attempt is NEVER removed — it is retained
 *   > business schema from an earlier installation, and destroying it would be
 *   > the worst possible failure mode.
 *
 * Therefore every step records whether it *created* something or merely *found*
 * it already present. Only created things are undone.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Installation;

if (!defined('_PS_VERSION_')) {
    exit;
}

class InstallJournal
{
    public const KIND_TABLE = 'table';
    public const KIND_TAB = 'tab';
    public const KIND_CONFIGURATION = 'configuration';
    public const KIND_HOOK = 'hook';

    /**
     * Entries in the order they were performed.
     *
     * @var array<int, array{kind:string, identifier:string, created:bool, payload:array}>
     */
    private $entries = [];

    /** Human-readable trace of every step, successful or not. */
    private $trace = [];

    /**
     * Record something this attempt created and which must be undone on failure.
     */
    public function recordCreated(string $kind, string $identifier, array $payload = []): void
    {
        $this->entries[] = [
            'kind' => $kind,
            'identifier' => $identifier,
            'created' => true,
            'payload' => $payload,
        ];
        $this->trace[] = sprintf('created %s "%s"', $kind, $identifier);
    }

    /**
     * Record something that already existed and was adopted.
     * It is deliberately NOT undoable.
     */
    public function recordAdopted(string $kind, string $identifier): void
    {
        $this->entries[] = [
            'kind' => $kind,
            'identifier' => $identifier,
            'created' => false,
            'payload' => [],
        ];
        $this->trace[] = sprintf('adopted existing %s "%s" (will not be rolled back)', $kind, $identifier);
    }

    public function note(string $message): void
    {
        $this->trace[] = $message;
    }

    /**
     * Entries to undo, most recent first.
     *
     * @return array<int, array{kind:string, identifier:string, created:bool, payload:array}>
     */
    public function undoable(): array
    {
        $created = array_values(array_filter(
            $this->entries,
            static function (array $entry) {
                return $entry['created'] === true;
            }
        ));

        return array_reverse($created);
    }

    /** @return array<int, array{kind:string, identifier:string, created:bool, payload:array}> */
    public function entries(): array
    {
        return $this->entries;
    }

    /** @return string[] */
    public function trace(): array
    {
        return $this->trace;
    }

    public function wasCreated(string $kind, string $identifier): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry['kind'] === $kind && $entry['identifier'] === $identifier && $entry['created']) {
                return true;
            }
        }

        return false;
    }
}
