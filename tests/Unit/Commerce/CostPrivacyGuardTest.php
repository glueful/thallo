<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Commerce;

use Glueful\Extensions\Commerce\Support\CostFields;
use PHPUnit\Framework\TestCase;

/**
 * Supplementary: response and denied-write tests are the protection; this only flags a new cost
 * reference for review.
 *
 * Any word-boundary use of a `CostFields::KEYS` name in Thallo's own source (core/src,
 * packages/{name}/src, admin/src; tests excluded) must sit in a file listed in {@see self::ALLOWED}.
 * A new reference elsewhere fails here so someone checks it against View costs / Edit costs
 * (cost, barcode and scanning design §5) and the surface tests in CostPrivacySurfacesTest, then
 * adds the file below.
 */
final class CostPrivacyGuardTest extends TestCase
{
    /** Repo-relative paths, or glob patterns, allowed to name a cost field. */
    private const ALLOWED = [
        'packages/thallo-commerce/src/Authorization/ThalloCostAccessPolicy.php',
        // Variant cost and barcode fields (cost, barcode and scanning plan, Task 5): the payload
        // builders and the two forms that use them.
        'admin/src/queries/commerceCatalog.ts',
        'admin/src/pages/commerce/products/components/PricingStockCard.vue',
        'admin/src/pages/commerce/products/components/VariantsPanel.vue',
        // Generated OpenAPI types.
        'admin/src/api/*schema.d.ts',
    ];

    public function testCostFieldsAreReferencedOnlyWhereReviewed(): void
    {
        $root = dirname(__DIR__, 3);
        $pattern = '/\b(' . implode('|', array_map('preg_quote', CostFields::KEYS)) . ')\b/';

        $unexpected = [];
        foreach ($this->sourceFiles($root) as $relative) {
            if ($this->allowed($relative)) {
                continue;
            }
            $contents = (string) file_get_contents($root . '/' . $relative);
            if (preg_match_all($pattern, $contents, $matches) > 0) {
                $unexpected[] = $relative . ' (' . implode(', ', array_unique($matches[1])) . ')';
            }
        }

        self::assertSame([], $unexpected, "New cost-field references; review them, then allow the file:\n"
            . implode("\n", $unexpected));
    }

    public function testTheScanSeesTheAllowedFiles(): void
    {
        $files = $this->sourceFiles(dirname(__DIR__, 3));

        self::assertContains('packages/thallo-commerce/src/Authorization/ThalloCostAccessPolicy.php', $files);
        self::assertContains('admin/src/api/schema.d.ts', $files);
    }

    /** @return list<string> repo-relative */
    private function sourceFiles(string $root): array
    {
        $dirs = [$root . '/core/src', $root . '/admin/src', ...(glob($root . '/packages/*/src') ?: [])];
        $files = [];
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $file) {
                /** @var \SplFileInfo $file */
                $path = $file->getPathname();
                if (
                    !$file->isFile()
                    || preg_match('/\.(php|ts|vue|js)$/', $path) !== 1
                    || str_contains($path, '/__tests__/')
                    || str_contains($path, '/node_modules/')
                    || preg_match('/\.spec\.ts$/', $path) === 1
                ) {
                    continue;
                }
                $files[] = substr($path, strlen($root) + 1);
            }
        }
        sort($files);

        return $files;
    }

    private function allowed(string $relative): bool
    {
        foreach (self::ALLOWED as $allowed) {
            if (fnmatch($allowed, $relative)) {
                return true;
            }
        }

        return false;
    }
}
