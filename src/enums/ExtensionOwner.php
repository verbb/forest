<?php
namespace verbb\forest\enums;

enum ExtensionOwner: string
{
    case Forest = 'forest';
    case Project = 'project';
    case Twig = 'twig';
    case TwigExtra = 'twig-extra';
    case Craft = 'craft';
    case Peer = 'peer';
    case Unknown = 'unknown';
    case Reserved = 'external-unverified';
}
