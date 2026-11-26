<?php

declare(strict_types=1);

namespace MongoDB\Tests\Builder;

use Generator;
use MongoDB\Builder\Expression;
use MongoDB\Builder\Variable;
use MongoDB\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VariableTest extends TestCase
{
    public function testVariable(): void
    {
        $variable = Variable::variable('foo');
        $this->assertSame('foo', $variable->name);
        $this->assertInstanceOf(Expression\ResolvesToAny::class, $variable);
        $this->assertInstanceOf(Expression\Variable::class, $variable);
    }

    public function testVariableRejectDollarPrefix(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Expression\Variable('$$foo');
    }

    #[DataProvider('provideVariableBuilders')]
    public function testSystemVariables($factory): void
    {
        $variable = $factory();
        $this->assertInstanceOf(Expression\Variable::class, $variable);
        $this->assertStringStartsNotWith('$$', $variable->name);
    }

    public static function provideVariableBuilders(): Generator
    {
        yield 'now' => [static fn () => Variable::now()];
        yield 'clusterTime' => [static fn () => Variable::clusterTime()];
        yield 'root' => [static fn () => Variable::root()];
        yield 'current' => [static fn () => Variable::current()];
        yield 'remove' => [static fn () => Variable::remove()];
        yield 'descend' => [static fn () => Variable::descend()];
        yield 'prune' => [static fn () => Variable::prune()];
        yield 'keep' => [static fn () => Variable::keep()];
        yield 'searchMeta' => [static fn () => Variable::searchMeta()];
        yield 'userRoles' => [static fn () => Variable::userRoles()];
    }

    public function testCurrent(): void
    {
        $variable = Variable::current();
        $this->assertInstanceOf(Expression\Variable::class, $variable);
        $this->assertSame('CURRENT', $variable->name);

        $variable = Variable::current('foo');
        $this->assertInstanceOf(Expression\Variable::class, $variable);
        $this->assertSame('CURRENT.foo', $variable->name);
    }

    public function testCustomVariable(): void
    {
        $this->assertInstanceOf(Expression\Variable::class, Variable::variable('foo'));
    }
}
