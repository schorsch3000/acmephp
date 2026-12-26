<?php

declare(strict_types=1);

namespace AcmePhp\Tools\Php74;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\UnionType;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use Rector\Rector\AbstractRector;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Prepares the enums for the PHP 7.4 build, where Rector turns them into
 * classes with string constants: enum types become "string", "->value" on
 * an enum disappears, and from()/tryFrom()/cases() go through
 * AcmePhp\Internal\EnumCompat.
 *
 * Must run before the downgrade sets, while the enums still exist.
 */
final class EnumToStringRector extends AbstractRector
{
    private const ENUM_INTERFACES = ['BackedEnum', 'UnitEnum'];

    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
    ) {
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Replace enum types and enum API calls for the PHP 7.4 build', []);
    }

    public function getNodeTypes(): array
    {
        return [Param::class, Property::class, ClassMethod::class, Function_::class, Closure::class, ArrowFunction::class, StaticCall::class, PropertyFetch::class];
    }

    public function refactor(Node $node): ?Node
    {
        if ($node instanceof StaticCall) {
            return $this->refactorStaticCall($node);
        }

        if ($node instanceof PropertyFetch) {
            return $this->isName($node->name, 'value') && $this->isEnumType($node->var) ? $node->var : null;
        }

        if ($node instanceof Param || $node instanceof Property) {
            $type = $this->transformType($node->type);
            if ($type === $node->type) {
                return null;
            }

            $node->type = $type;

            return $node;
        }

        $type = $this->transformType($node->returnType);
        if ($type === $node->returnType) {
            return null;
        }

        $node->returnType = $type;

        return $node;
    }

    private function refactorStaticCall(StaticCall $call): ?Node
    {
        if (!$call->name instanceof Identifier || !in_array($call->name->toString(), ['from', 'tryFrom', 'cases'], true)) {
            return null;
        }

        if ($call->class instanceof Name) {
            $class = $this->getName($call->class);
            if ($class === null || !$this->isEnumClass($class)) {
                return null;
            }

            $enum = new ClassConstFetch(new FullyQualified($class), 'class');
        } else {
            // $enum::tryFrom() with a class-string<BackedEnum> variable
            $type = $this->getType($call->class);
            if (!$type->isClassString()->yes() || !$this->isEnumObjectType($type->getClassStringObjectType())) {
                return null;
            }

            $enum = $call->class;
        }

        $args = [new Arg($enum), ...$call->args];

        return new StaticCall(new FullyQualified('AcmePhp\Internal\EnumCompat'), $call->name, $args);
    }

    private function isEnumType(Node\Expr $expr): bool
    {
        return $this->isEnumObjectType($this->getType($expr));
    }

    private function isEnumObjectType(Type $type): bool
    {
        if ($type->isEnum()->yes()) {
            return true;
        }

        foreach (self::ENUM_INTERFACES as $interface) {
            if ((new ObjectType($interface))->isSuperTypeOf($type)->yes()) {
                return true;
            }
        }

        return false;
    }

    private function isEnumClass(string $class): bool
    {
        if (in_array($class, self::ENUM_INTERFACES, true)) {
            return true;
        }

        return $this->reflectionProvider->hasClass($class) && $this->reflectionProvider->getClass($class)->isEnum();
    }

    /**
     * @template T of Identifier|Name|ComplexType|null
     *
     * @param T $type
     *
     * @return T|Identifier|NullableType
     */
    private function transformType(Identifier|Name|ComplexType|null $type): Identifier|Name|ComplexType|null
    {
        if ($type instanceof Name) {
            $class = $this->getName($type);

            return $class !== null && $this->isEnumClass($class) ? new Identifier('string') : $type;
        }

        if ($type instanceof NullableType) {
            $inner = $this->transformType($type->type);

            return $inner === $type->type ? $type : new NullableType($inner);
        }

        if (!$type instanceof UnionType) {
            return $type;
        }

        $changed = false;
        $types = [];
        foreach ($type->types as $member) {
            $new = $this->transformType($member);
            $changed = $changed || $new !== $member;
            $key = $new instanceof Identifier ? $new->toLowerString() : spl_object_id($new);
            $types[$key] = $new;
        }

        if (!$changed) {
            return $type;
        }

        if (count($types) === 1) {
            return reset($types);
        }

        if (count($types) === 2 && isset($types['null'], $types['string'])) {
            return new NullableType(new Identifier('string'));
        }

        return new UnionType(array_values($types));
    }
}
