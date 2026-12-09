<?php
namespace verbb\forest\web\twig\nodes;

use Twig\Compiler;
use Twig\Node\CheckToStringNode;
use Twig\Node\CoercesChildrenToStringInterface;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\Binary\AbstractBinary;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\GetAttrExpression;
use Twig\Node\Expression\NameExpression;
use Twig\Node\Expression\OperatorEscapeInterface;
use Twig\Node\Expression\Variable\LocalVariable;

class EmptyCoalesceExpression extends AbstractBinary implements OperatorEscapeInterface, CoercesChildrenToStringInterface
{
    // Public Methods
    // =========================================================================

    public function __construct(AbstractExpression $left, AbstractExpression $right, int $lineno)
    {
        // Relax only the coalesced access chain, never function arguments or keys.
        $node = $left;

        while ($node instanceof GetAttrExpression) {
            $node->setAttribute('ignore_strict_check', true);
            $node->setAttribute('optimizable', false);
            $node = $node->getNode('node');
        }

        if ($node instanceof NameExpression) {
            $node->setAttribute('ignore_strict_check', true);
        }

        parent::__construct($left, $right, $lineno);
    }

    public function compile(Compiler $compiler): void
    {
        $name = $compiler->getVarName();
        $value = '$' . $name;
        $left = $this->getNode('left');

        // Inside an autoescaped print, Twig wraps the left operand in `escape`, which would turn an empty
        // collection into the string "[]" before it's checked. Check the value itself, then escape it.
        // With the sandbox extension loaded, as it is in Craft, the escaped operand is also wrapped in a
        // to-string check, so look inside that too. The value keeps its own check before it's tested.
        $filter = $left instanceof CheckToStringNode ? $left->getNode('expr') : $left;

        if ($filter instanceof FilterExpression && $filter->hasAttribute('twig_callable') && $filter->getAttribute('twig_callable')->getName() === 'escape') {
            $escaped = clone $filter;
            $escaped->setNode('node', new LocalVariable($name, $filter->getTemplateLine()));

            $compiler->raw('(\\Twig\\Extension\\CoreExtension::testEmpty(' . $value . ' = ')
                ->subcompile($filter->getNode('node'))
                ->raw(') ? ')
                ->subcompile($this->getNode('right'))
                ->raw(' : ')
                ->subcompile($escaped)
                ->raw(')');

            return;
        }

        $compiler->raw('(\\Twig\\Extension\\CoreExtension::testEmpty(' . $value . ' = ')
            ->subcompile($left)
            ->raw(') ? ')
            ->subcompile($this->getNode('right'))
            ->raw(' : ' . $value . ')');
    }

    public function operator(Compiler $compiler): Compiler
    {
        return $compiler->raw('???');
    }

    public function getOperandNamesToEscape(): array
    {
        return ['left', 'right'];
    }

    public function getStringCoercedChildNames(): array
    {
        // Twig empty can invoke Stringable; use Twig's own sandbox visitor check.
        return ['left'];
    }
}
