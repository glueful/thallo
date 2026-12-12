<?php

declare(strict_types=1);

namespace Thallo\Core\Tests\Unit\Render;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Thallo\Render\Twig\RenderDepthExtension;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;

/** A template that never ends is stopped at the nesting limit; one that only nests deeply renders. */
final class RenderDepthTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/thallo-render-depth-' . bin2hex(random_bytes(4));
        mkdir($this->cacheDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->cacheDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->cacheDir);
    }

    /**
     * TwigFactory's options, over templates held in memory.
     *
     * @param array<string,string> $templates
     */
    private function env(array $templates, RenderDepthExtension $depth): Environment
    {
        $env = new Environment(new ArrayLoader($templates), [
            'autoescape' => 'html',
            'cache' => $this->cacheDir,
            'auto_reload' => true,
            'strict_variables' => false,
        ]);
        $env->addExtension($depth);
        return $env;
    }

    public function testAFiniteNestedMenuRenders(): void
    {
        $item = ['kids' => []];
        for ($level = 1; $level < 40; $level++) {
            $item = ['kids' => [$item]];
        }
        $depth = new RenderDepthExtension();
        $html = $this->env([
            'm.twig' => "x{% for k in i.kids %}{% include 'm.twig' with {i: k} only %}{% endfor %}",
        ], $depth)->render('m.twig', ['i' => $item]);

        self::assertSame(40, substr_count($html, 'x'));
        self::assertSame(0, $depth->depth());
    }

    /** @return iterable<string, array{array<string,string>, string}> */
    public static function endless(): iterable
    {
        yield 'an include behind a condition' => [
            ['page.twig' => "{% if true %}{% include 'page.twig' %}{% endif %}"],
            'page.twig > page.twig',
        ];
        yield 'two includes at each level' => [
            ['page.twig' => "{% include 'page.twig' %}{% include 'page.twig' %}"],
            'page.twig > page.twig',
        ];
        yield 'a macro that calls itself' => [
            ['page.twig' => '{% macro m() %}{{ _self.m() }}{% endmacro %}{{ _self.m() }}'],
            'page.twig#m > page.twig#m',
        ];
        yield 'a block that prints itself' => [
            ['page.twig' => "{% block b %}{{ block('b') }}{% endblock %}"],
            'page.twig#b > page.twig#b',
        ];
        yield 'two templates that extend each other' => [
            ['page.twig' => "{% extends 'base.twig' %}", 'base.twig' => "{% extends 'page.twig' %}"],
            'page.twig > base.twig > page.twig',
        ];
    }

    /** @param array<string,string> $templates */
    #[DataProvider('endless')]
    public function testATemplateThatNeverEndsIsStopped(array $templates, string $named): void
    {
        $depth = new RenderDepthExtension();
        $env = $this->env($templates + ['ok.twig' => '{% block b %}fine{% endblock %}'], $depth);
        try {
            $env->render('page.twig');
            self::fail('the render was not stopped');
        } catch (RuntimeError $e) {
            self::assertStringContainsString('nests more than 128 deep', $e->getMessage());
            self::assertStringContainsString($named, $e->getMessage());
        }
        self::assertSame(0, $depth->depth());
        self::assertSame('fine', $env->render('ok.twig'));
    }

    public function testTheLimitNamesTheTemplatesGoingRound(): void
    {
        $env = $this->env(
            ['_tree.twig' => "{% if true %}{% include '_tree.twig' %}{% endif %}"],
            new RenderDepthExtension(),
        );
        try {
            $env->render('_tree.twig');
            self::fail('the render was not stopped');
        } catch (RuntimeError $e) {
            // Twig adds its own ' in "_tree.twig" at line 1' to the full message.
            self::assertStringEndsWith('_tree.twig > _tree.twig > _tree.twig', $e->getRawMessage());
        }
    }

    public function testExactlyTheLimitIsAllowed(): void
    {
        $templates = ['t.twig' => "x{% if n > 1 %}{% include 't.twig' with {n: n - 1} only %}{% endif %}"];
        $env = $this->env($templates, new RenderDepthExtension(3));

        self::assertSame('xxx', $env->render('t.twig', ['n' => 3]));
        $this->expectException(RuntimeError::class);
        $this->expectExceptionMessage('nests more than 3 deep');
        $env->render('t.twig', ['n' => 4]);
    }
}
