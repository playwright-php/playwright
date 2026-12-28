<?php

declare(strict_types=1);

/*
 * This file is part of the community-maintained Playwright PHP project.
 * It is not affiliated with or endorsed by Microsoft.
 *
 * (c) 2025-Present - Playwright PHP - https://github.com/playwright-php
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Playwright\Tests\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use Playwright\Exception\PlaywrightException;
use Playwright\Frame\FrameInterface;
use Playwright\Locator\LocatorInterface;
use Playwright\Page\PageInterface;

trait EvaluationSemanticsTrait
{
    abstract protected function target(string $scope): PageInterface|LocatorInterface|FrameInterface;

    /** @return iterable<string, array{string}> */
    abstract public static function scopes(): iterable;

    /** @return iterable<string, array{string, string}> */
    public static function scriptsReturningFunctions(): iterable
    {
        $scripts = [
            'assignment' => 'window.calls = 0; window.run = () => ++window.calls;',
            'parenthesized assignment' => '(window.run = () => ++window.calls)',
            'reference' => 'window.run',
            'IIFE' => '(() => () => ++window.calls)()',
            'class expression' => '(class Returned { constructor() { ++window.calls; } })',
            'resolved promise' => 'Promise.resolve(() => ++window.calls)',
            'declaration and reference' => 'function run() { return ++window.calls; } run;',
        ];
        foreach (self::scopes() as [$scope]) {
            foreach ($scripts as $name => $script) {
                yield $scope.' '.$name => [$scope, $script];
            }
        }
    }

    #[DataProvider('scriptsReturningFunctions')]
    public function testScriptsNeverImplicitlyInvokeReturnedFunctions(string $scope, string $script): void
    {
        $target = $this->target($scope);
        $target->evaluate('window.calls = 0; window.run = () => ++window.calls; 0');

        $target->evaluate($script);

        $this->assertSame(0, $target->evaluate('window.calls'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function explicitFunctions(): iterable
    {
        $functions = [
            'arrow' => '() => ++window.calls',
            'named function' => 'function run() { return ++window.calls; }',
            'anonymous function' => 'function () { return ++window.calls; }',
            'async arrow' => 'async () => ++window.calls',
            'async function' => '/* leading */ async function run() { return ++window.calls; }',
            'parentheses and comments' => '(/* leading */ (() => ++window.calls) /* trailing */)',
            'trailing semicolon' => 'function run() { return ++window.calls; };',
        ];
        foreach (self::scopes() as [$scope]) {
            foreach ($functions as $name => $function) {
                yield $scope.' '.$name => [$scope, $function];
            }
        }
    }

    #[DataProvider('explicitFunctions')]
    public function testExplicitFunctionsAreInvokedExactlyOnce(string $scope, string $function): void
    {
        $target = $this->target($scope);
        $target->evaluate('window.calls = 0');

        $this->assertSame(1, $target->evaluate($function));
        $this->assertSame(1, $target->evaluate('window.calls'));
    }

    #[DataProvider('scopes')]
    public function testScriptsKeepTheirMeaningAndRunExactlyOnce(string $scope): void
    {
        $target = $this->target($scope);
        $target->evaluate('window.calls = 0');

        $this->assertSame(42, $target->evaluate('{ answer: 42 }'));
        $this->assertSame(1, $target->evaluate('++window.calls'));
        $this->assertSame(2, $target->evaluate('window.calls++; window.calls;'));
        $this->assertSame(2, $target->evaluate('window.calls'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function failures(): iterable
    {
        $scripts = [
            'script exception' => '++window.calls; throw new Error("evaluation failure")',
            'function exception' => '() => { ++window.calls; throw new SyntaxError("evaluation failure"); }',
            'rejected promise' => '++window.calls; Promise.reject(new Error("evaluation failure"))',
            'async rejection' => 'async () => { ++window.calls; throw new Error("evaluation failure"); }',
        ];
        foreach (self::scopes() as [$scope]) {
            foreach ($scripts as $name => $script) {
                yield $scope.' '.$name => [$scope, $script];
            }
        }
    }

    #[DataProvider('failures')]
    public function testFailuresReachPhpWithoutRepeatingSideEffects(string $scope, string $script): void
    {
        $target = $this->target($scope);
        $target->evaluate('window.calls = 0');
        try {
            $target->evaluate($script);
            $this->fail('The JavaScript error must reach PHP.');
        } catch (PlaywrightException $error) {
            $this->assertStringContainsString('evaluation failure', $error->getMessage());
        }
        $this->assertSame(1, $target->evaluate('window.calls'));
    }

    #[DataProvider('scopes')]
    public function testArgumentsAndMatchedElementsArePreserved(string $scope): void
    {
        $target = $this->target($scope);
        if ('locator' === $scope) {
            $this->assertSame(['tag' => 'BUTTON', 'value' => 42], $target->evaluate('(element, arg) => ({ tag: element.tagName, value: arg.value * 2 })', ['value' => 21]));
        } else {
            $this->assertSame(42, $target->evaluate('arg => arg.value * 2', ['value' => 21]));
        }
    }
}
