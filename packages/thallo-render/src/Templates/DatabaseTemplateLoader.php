<?php

declare(strict_types=1);

namespace Thallo\Render\Templates;

use Glueful\Bootstrap\ApplicationContext;
use Glueful\Cache\CacheStore;
use Psr\Log\LoggerInterface;
use Thallo\Tenancy\Cache\TenantCacheSegment;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Loader\LoaderInterface;
use Twig\Source;

/**
 * Twig loader over the override rows for ONE theme (spec §3). The override map is
 * memoized for a single render — reset() clears it (called via
 * RenderTemplateLoader::resetForRender() before every render); freshness is
 * reload-per-render + version-keyed compile-cache keys, NEVER events.
 *
 * getSourceContext() re-runs the policy scan before the source reaches the compiler:
 * rows written around the admin API (SQL, migrations) are still enforced. The compile
 * cache is keyed to the version uuid AND TemplatePolicy::CACHE_VERSION, so the scan
 * runs once per saved version per policy revision. An edit that no longer passes is not
 * used: {@see RenderTemplateLoader} draws the theme's own file instead. Only the policy
 * counts here: what a block's type asks of its template is asked when that is saved, and
 * a type that changed later does not take the block off the site.
 */
final class DatabaseTemplateLoader implements LoaderInterface
{
    /** A month, the longest that every store keeps something; then it is worked out again. */
    private const REMEMBERED = 2_592_000;

    /** @var array<string,string>|null path => current_version_uuid; null = reload */
    private ?array $map = null;

    /** @var array<string,bool> cache key => whether that version passes the policy */
    private array $passed = [];

    private ?CacheStore $cache = null;

    /** Whether what other processes found was read for this render. */
    private bool $recalled = false;

    private ?LoggerInterface $logger = null;
    private ?string $mapOf = null;

    public function __construct(
        private readonly TemplateRepository $repo,
        private readonly TemplateLinter $linter,
        /** The active theme's name, or what gives it when a worker's next job may have another. */
        private readonly string|\Closure $theme,
        private readonly ?TenantCacheSegment $tenantCache = null,
        private readonly ?ApplicationContext $context = null,
    ) {
    }

    private function theme(): string
    {
        return is_string($this->theme) ? $this->theme : ($this->theme)();
    }

    public function reset(): void
    {
        $this->map = null;
        $this->recalled = false;
    }

    /**
     * @return array<string,string> path => current_version_uuid, with the
     *     TemplatePolicy::DISK_ONLY_TEMPLATES pins stripped out. Those two paths are a
     *     CLOSED policy pin (spec: admin-contributed-templates, disk-only pins) — a row
     *     for either path must stay invisible at render even if it was written straight
     *     to the DB (SQL, migration) bypassing the admin API's read-only gate. Filtering
     *     here — before exists()/getSourceContext()/getCacheKey() all consult the same
     *     map — makes the composite loader (RenderTemplateLoader) fall through to the
     *     filesystem for these two names exactly as if no override existed.
     */
    private function map(): array
    {
        $theme = $this->theme();
        if ($theme !== $this->mapOf) {
            $this->reset();
            $this->mapOf = $theme;
        }
        return $this->map ??= array_diff_key(
            $this->repo->overrideMap($theme),
            TemplatePolicy::DISK_ONLY_TEMPLATES,
        );
    }

    public function exists(string $name): bool
    {
        return isset($this->map()[$name]);
    }

    /** Where to say that an edit is not used. */
    public function logTo(LoggerInterface $logger): void
    {
        $this->logger = $logger;
    }

    /** Where the next process finds which edits pass; without it each works that out for itself. */
    public function rememberIn(?CacheStore $cache): void
    {
        $this->cache = $cache;
    }

    /**
     * Whether the edit may be used. Its source is read once for each version and policy, which its cache
     * key names. The answer only says which template is drawn: no source is compiled on the word of it.
     */
    public function passes(string $name): bool
    {
        $key = $this->getCacheKey($name);
        if (!isset($this->passed[$key]) && !$this->recalled) {
            // At most once for a page, however many edits are on it.
            $this->recalled = true;
            $this->passed += $this->kept();
        }
        if (isset($this->passed[$key])) {
            return $this->passed[$key];
        }
        $row = $this->repo->findCurrentSource($this->theme(), $name);
        $refusal = $row === null ? null : $this->refusal($name, $row['source']);
        if ($row === null || $row['version_uuid'] !== $this->map()[$name]) {
            // Saved again or switched off since the map was read, so this says nothing about that version.
            return $row !== null && $refusal === null;
        }
        if ($refusal !== null) {
            $this->logger?->warning('thallo-render: a saved template edit is not used', [
                'template' => $name,
                'error' => $refusal,
            ]);
        }
        $this->passed[$key] = $refusal === null;
        $this->keep();
        return $this->passed[$key];
    }

    /**
     * @internal where the answers for the edits of one theme are kept, by their cache keys. Another
     * version of Twig may read a template another way. What is compiled has that version in its name
     * already, from Twig itself.
     */
    public static function answersKey(string $prefix, string $theme, int $policy, string $twig): string
    {
        return 'theme:edits:' . hash('sha256', implode("\0", [$prefix, $theme, $policy, $twig]));
    }

    private function whereKept(): string
    {
        return self::answersKey(
            $this->prefix(),
            $this->theme(),
            TemplatePolicy::CACHE_VERSION,
            Environment::VERSION,
        );
    }

    /** @return array<string,bool> */
    private function kept(): array
    {
        try {
            $kept = $this->cache?->get($this->whereKept());
        } catch (\Throwable) {
            return []; // the answers are worked out again
        }
        return is_array($kept) ? array_filter($kept, 'is_bool') : [];
    }

    /** With what other processes found meanwhile, and without what is no longer in use. */
    private function keep(): void
    {
        $current = [];
        foreach (array_keys($this->map()) as $name) {
            $current[$this->getCacheKey($name)] = true;
        }
        try {
            $this->cache?->set(
                $this->whereKept(),
                array_intersect_key($this->passed + $this->kept(), $current),
                self::REMEMBERED,
            );
        } catch (\Throwable) {
            // The answers stand without it; the next process works them out again.
        }
    }

    private function prefix(): string
    {
        return $this->tenantCache !== null && $this->context !== null
            ? $this->tenantCache->segment($this->context, 'template')
            : '';
    }

    public function getCacheKey(string $name): string
    {
        $version = $this->map()[$name]
            ?? throw new LoaderError(sprintf('Template "%s" has no active DB override.', $name));
        // The policy version is part of the key (spec §3/§4): the compile-time lint
        // only runs on compile, so a policy TIGHTENING must orphan every previously
        // compiled DB template — otherwise old compilations keep executing unchecked.
        return $this->prefix() . 'db:' . $this->theme() . ':' . $name . ':' . $version
            . ':policy:' . TemplatePolicy::CACHE_VERSION;
    }

    public function isFresh(string $name, int $time): bool
    {
        return true; // versions are immutable; a save (or policy bump) is a NEW cache key
    }

    public function getSourceContext(string $name): Source
    {
        $row = $this->repo->findCurrentSource($this->theme(), $name);
        if ($row === null) {
            throw new LoaderError(sprintf('Template "%s" has no active DB override.', $name));
        }
        $refusal = $this->refusal($name, $row['source']);
        if ($refusal !== null) {
            throw new LoaderError($refusal);
        }
        return new Source($row['source'], $name);
    }

    /** @return ?string why this source may not be used; null: it may */
    private function refusal(string $name, string $source): ?string
    {
        $violations = $this->linter->lintPolicy($source, $name);
        return $violations === [] ? null : sprintf(
            'DB template "%s" (theme "%s") violates the template policy: %s',
            $name,
            $this->theme(),
            implode('; ', array_map(
                static fn (array $v): string => sprintf('line %d: %s', $v['line'], $v['message']),
                $violations,
            )),
        );
    }
}
