<?php
/**
 * TWIZA Solidarity — the module's own source, read once.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY. IT OPENS FILES AND NOTHING ELSE.                            │
 * │                                                                         │
 * │  No database, no configuration, no writes of any kind. The diagnostics  │
 * │  that use it are read-only by contract, and a shared helper underneath  │
 * │  them must not be the thing that breaks that.                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY IT EXISTS
 *
 * Several diagnostics ask questions about the shipped source rather than about
 * the data: does any file write `stock_available`, does any file call the
 * `StockAvailable` API, does any file register an undeclared hook. Each of them
 * used to walk the module tree itself, read every PHP file itself, and run
 * `token_get_all()` over each one itself.
 *
 * Measured on this installation before this class existed: 597 checks in
 * 1 037 ms, of which `ParityIntegrityRepository` alone was 494 ms for THIRTY
 * checks, while repositories running fifty database checks cost forty.
 *
 * The worst of it was quadratic, and it was mine. `rawSource($basename)` —
 * added in P15 to fix a scanner that was reading its own documentation as a
 * breach — walked the WHOLE tree to find one file by name, and was called once
 * per file inside a loop over every file. 211 files became roughly 44 500
 * directory visits per page load (ADR-199).
 *
 * WHAT IT GUARANTEES
 *
 *   - one directory walk per directory, per request;
 *   - one `file_get_contents` per file, per request;
 *   - at most one `token_get_all` per file PER FORM, per request.
 *
 * Nothing here changes what the scanners conclude. It changes how many times
 * they read the same bytes to conclude it — and the phase proved that by
 * fingerprinting all 597 checks before and after and requiring the md5 to
 * match.
 *
 * A note on the cache: it lives for one request. A web request never rewrites
 * the module's own source halfway through, and the verification that injects a
 * deliberate breach calls `reset()` between scans — which is also what makes
 * "prove the test fails when the defect is reintroduced" possible at all.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Source;

final class ModuleSourceIndex
{
    /** @var self|null */
    private static $shared;

    /** @var string */
    private $base;

    /**
     * Every module tree the scanners read, the first being `$base`.
     *
     * ADR-343 — the fair allocator left for twizaallocation with the same
     * layout (src/Application/Allocation, src/Simulation, cli/…). The checks
     * that guarded it from here still read it, at the same relative paths,
     * so a diagnostic concludes exactly what it concluded when both trees
     * were one. Reading source is an audit, never a runtime dependency.
     *
     * @var string[]
     */
    private $bases;

    /** @var array<string, string[]> directory => absolute paths */
    private $paths = [];

    /** @var array<string, string> */
    private $raw = [];

    /** @var array<string, string> */
    private $withoutComments = [];

    /** @var array<string, string> */
    private $withoutCommentsAndStrings = [];

    /**
     * How many times each file was actually opened.
     *
     * Not a statistic — a tripwire. Used correctly every count is 1, and a
     * diagnostic reports any file read twice. That is what a scanner going
     * back to walking the tree on its own would look like from here.
     *
     * @var array<string, int>
     */
    private $diskReads = [];

    /** @var int */
    private $directoryWalks = 0;

    public function __construct(?string $base = null)
    {
        $this->base = rtrim($base ?: (_PS_MODULE_DIR_ . 'twizasolidarity'), '/');
        $this->bases = [$this->base];

        /* Only the default index spans both trees: a caller naming its own
           base asked about that tree alone. */
        if ($base === null && is_dir(_PS_MODULE_DIR_ . 'twizaallocation/src')) {
            $this->bases[] = rtrim(_PS_MODULE_DIR_ . 'twizaallocation', '/');
        }
    }

    /** The file at this module-relative path, in whichever tree holds it; '' when none does. */
    public function locate(string $relative): string
    {
        foreach ($this->bases as $base) {
            if (is_file($base . '/' . ltrim($relative, '/'))) {
                return $base . '/' . ltrim($relative, '/');
            }
        }

        return '';
    }

    /**
     * The instance the diagnostics share for one request.
     *
     * A shared instance rather than a parameter threaded through fourteen
     * repository constructors: the repositories are built independently by
     * `DiagnosticsService`, and the point of this class is that they stop
     * doing the same work separately. Each of them still accepts one in its
     * constructor, so a test can hand over its own.
     */
    public static function shared(): self
    {
        if (self::$shared === null) {
            self::$shared = new self();
        }

        return self::$shared;
    }

    /**
     * Drop everything remembered.
     *
     * For fixtures and for the verification that injects a deliberate breach
     * and re-scans. Nothing in normal operation calls it: within one request
     * the source cannot change, and between requests there is nothing to drop.
     */
    public static function reset(): void
    {
        self::$shared = null;
    }

    /** The module directory this index reads. */
    public function base(): string
    {
        return $this->base;
    }

    /**
     * Every PHP file under these module-relative directories.
     *
     * Walked once per directory. The result is sorted, so two scanners asking
     * the same question get the same order — an unordered walk made one
     * scanner's findings depend on the filesystem's mood.
     *
     * @param string[] $directories
     *
     * @return string[] absolute paths
     */
    public function paths(array $directories): array
    {
        $out = [];

        foreach ($directories as $directory) {
            $key = trim($directory, '/');

            if (!isset($this->paths[$key])) {
                $this->paths[$key] = $this->walkAll($key);
            }

            foreach ($this->paths[$key] as $path) {
                $out[] = $path;
            }
        }

        return $out;
    }

    /** One file's source, exactly as it is on disk. */
    public function raw(string $path): string
    {
        if (!isset($this->raw[$path])) {
            $this->diskReads[$path] = (int) ($this->diskReads[$path] ?? 0) + 1;
            $this->raw[$path] = is_file($path) ? (string) file_get_contents($path) : '';
        }

        return $this->raw[$path];
    }

    /**
     * One file's source with comments removed.
     *
     * For scans that ask "does this file DO something". A rule described in a
     * docblock is not a rule the code follows, and P5 through P11 shipped a
     * guard that passed because the file said the right thing in a comment.
     */
    public function withoutComments(string $path): string
    {
        if (!isset($this->withoutComments[$path])) {
            $this->withoutComments[$path] = self::stripComments($this->raw($path));
        }

        return $this->withoutComments[$path];
    }

    /**
     * One file's source with comments AND string literals removed.
     *
     * For scans that ask "does this file CALL something", where a mention
     * inside a quoted string is not a call. `StockPublicationPolicy::describe()`
     * tells an operator, in words, that the write goes "Through PrestaShop's
     * own StockAvailable::setQuantity(), never by SQL" — and a scanner reading
     * that sentence reported the one file documenting the boundary as the file
     * crossing it (ADR-198's cousin, fixed in P15).
     */
    public function withoutCommentsAndStrings(string $path): string
    {
        if (!isset($this->withoutCommentsAndStrings[$path])) {
            $this->withoutCommentsAndStrings[$path] = self::stripCommentsAndStrings($this->raw($path));
        }

        return $this->withoutCommentsAndStrings[$path];
    }

    /**
     * How many files were opened more than once.
     *
     * Zero whenever the index is used as intended. A scanner that went back to
     * reading the tree itself would not show up here — but one that reset the
     * index mid-run, or asked for a path outside it, would.
     */
    public function filesReadMoreThanOnce(): int
    {
        $n = 0;

        foreach ($this->diskReads as $count) {
            if ($count > 1) {
                ++$n;
            }
        }

        return $n;
    }

    /** @return array<string, int> */
    public function readCounts(): array
    {
        return $this->diskReads;
    }

    public function filesRead(): int
    {
        return count($this->diskReads);
    }

    public function directoryWalks(): int
    {
        return $this->directoryWalks;
    }

    /**
     * @return string[]
     */
    /**
     * One directory, in every tree, as one sorted list — ordered by the path
     * INSIDE its module, so a file keeps its place whichever tree holds it.
     *
     * @return string[]
     */
    private function walkAll(string $key): array
    {
        ++$this->directoryWalks;

        $byRelative = [];

        foreach ($this->bases as $rank => $base) {
            foreach ($this->walk($base . '/' . $key) as $path) {
                $byRelative[substr($path, strlen($base)) . "\0" . $rank] = $path;
            }
        }

        ksort($byRelative, SORT_STRING);

        return array_values($byRelative);
    }

    private function walk(string $directory): array
    {

        if (!is_dir($directory)) {
            return [];
        }

        $out = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $out[] = $file->getPathname();
            }
        }

        /* A TOTAL order. `RecursiveDirectoryIterator` returns whatever the
           filesystem hands it, and a scanner whose findings arrive in a
           different order on each machine is a scanner nobody can compare. */
        sort($out);

        return $out;
    }

    private static function stripComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $out .= $token[1];

                continue;
            }
            $out .= $token;
        }

        return $out;
    }

    private static function stripCommentsAndStrings(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT,
                    T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                    /* A placeholder, so `'a' . 'b'` cannot become the token `ab`. */
                    $out .= ' "" ';

                    continue;
                }
                $out .= $token[1];

                continue;
            }
            $out .= $token;
        }

        return $out;
    }
}
