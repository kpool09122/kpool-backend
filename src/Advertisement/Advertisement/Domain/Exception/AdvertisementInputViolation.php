<?php

declare(strict_types=1);

namespace Source\Advertisement\Advertisement\Domain\Exception;

enum AdvertisementInputViolation: string
{
    case START_IN_PAST = 'start_in_past';
    case END_NOT_AFTER_START = 'end_not_after_start';
    case PERIOD_TOO_LONG = 'period_too_long';
    case INVALID_DESTINATION_URL = 'invalid_destination_url';
    case INVALID_CURRENCY = 'invalid_currency';
    case CPC_BELOW_MINIMUM = 'cpc_below_minimum';
    case BUDGET_BELOW_CPC = 'budget_below_cpc';
}
