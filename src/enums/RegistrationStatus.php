<?php
namespace verbb\forest\enums;

enum RegistrationStatus: string
{
    case Native = 'native';
    case Active = 'active';
    case SkippedCollision = 'skipped-collision';
    case ReservedExternal = 'reserved-external';
}
