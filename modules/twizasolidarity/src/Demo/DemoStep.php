<?php
/**
 * TWIZA Solidarity — one step of the demo, and the shape that makes it
 * safe to run twice.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A STEP DECIDES WHETHER IT HAS ALREADY HAPPENED. THE RUNNER DOES NOT.  │
 * │                                                                        │
 * │  The tempting shape is a ledger of « steps already run », and it is    │
 * │  wrong: it records what the seeder BELIEVES rather than what the       │
 * │  database HOLDS, and the two part company the first time somebody      │
 * │  deletes a row by hand. Every step here answers `existing()` by        │
 * │  looking, so a half-undone demo is completed rather than doubled.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Three methods, in the order the runner calls them:
 *
 *   `existing()`  what is already there — read-only, ALWAYS safe
 *   `plan()`      what would be written, as sentences a person can read
 *   `apply()`     write it, and return what was written
 *
 * `--dry-run` calls the first two and never the third. A step whose `plan()`
 * is empty is already done and is reported as such rather than skipped in
 * silence: « nothing to do » and « did not look » must not read alike.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo;

interface DemoStep
{
    /** A short stable key, used in output and in `--only=`. */
    public function key(): string;

    /** One line, in English, saying what this step is for. */
    public function title(): string;

    /**
     * What this step has already put in the database.
     *
     * READ-ONLY. Called by every mode including `--dry-run`, and called
     * again after `apply()` to verify rather than trust.
     *
     * @return array<string, mixed> counts and ids, free-form per step
     */
    public function existing(): array;

    /**
     * What `apply()` would do, given what `existing()` found.
     *
     * An empty list means the step is complete. Each entry is one sentence.
     *
     * @return array<int, string>
     */
    public function plan(): array;

    /**
     * Do it.
     *
     * Must be safe to call twice: anything `existing()` already found is
     * left exactly as it is, never rewritten « to be sure ».
     *
     * @return array{written: array<int, string>, refused: array<int, string>}
     */
    public function apply(): array;
}
