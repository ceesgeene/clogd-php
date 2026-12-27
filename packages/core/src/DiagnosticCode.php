<?php

declare(strict_types=1);

namespace Clogd;

/** The spec's diagnostic codes; the value is the normative code. */
enum DiagnosticCode: string
{
    case Unbalanced = 'E_UNBALANCED';
    case MissingSeparator = 'E_MISSING_SEPARATOR';
    case UnknownLevel = 'E_UNKNOWN_LEVEL';
    case InvalidLevelRange = 'E_INVALID_LEVEL_RANGE';
    case InvalidItem = 'E_INVALID_ITEM';
    case EmptyName = 'E_EMPTY_NAME';
    case UnknownGroup = 'E_UNKNOWN_GROUP';
    case RecursiveGroup = 'E_RECURSIVE_GROUP';
    case VetoInGroup = 'E_VETO_IN_GROUP';
    case InvalidFieldBlock = 'E_INVALID_FIELD_BLOCK';
    case InvalidFieldFilter = 'E_INVALID_FIELD_FILTER';
    case InvalidRegex = 'E_INVALID_REGEX';
    case SectionNoKey = 'E_SECTION_NO_KEY';
    case SectionEmptyKey = 'E_SECTION_EMPTY_KEY';
    case SectionMixedKeys = 'E_SECTION_MIXED_KEYS';
    case ReservedSink = 'E_RESERVED_SINK';
    case InvalidName = 'E_INVALID_NAME';
    case Unsupported = 'E_UNSUPPORTED';
    case UnknownSink = 'W_UNKNOWN_SINK';
    case UnknownVariable = 'W_UNKNOWN_VARIABLE';
    case NonportableRegex = 'W_NONPORTABLE_REGEX';

    public function isError(): bool
    {
        return str_starts_with($this->value, 'E_');
    }
}
