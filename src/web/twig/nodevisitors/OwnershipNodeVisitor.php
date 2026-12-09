<?php
namespace verbb\forest\web\twig\nodevisitors;

use verbb\forest\web\twig\Extension;

use Twig\Environment;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\NodeVisitor\NodeVisitorInterface;

/**
 * Checks name ownership once when a template compiles. It emits no code, so compiled templates keep
 * no dependency on Forest's state and a later change in another extension can't fail them.
 */
class OwnershipNodeVisitor implements NodeVisitorInterface
{
    // Public Methods
    // =========================================================================

    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): ?Node
    {
        if ($node instanceof ModuleNode) {
            $env->getExtension(Extension::class)->verify($node->getSourceContext());
        }

        return $node;
    }

    public function getPriority(): int
    {
        return 0;
    }
}
