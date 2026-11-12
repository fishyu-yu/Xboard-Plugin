<?php

declare(strict_types=1);

namespace Plugin\RealNameVerify\ThirdParty\Didit\Webhooks\Events;

use Plugin\RealNameVerify\ThirdParty\Didit\Webhooks\Event;

/**
 * An event whose `webhook_type` this SDK version does not know. The whole
 * payload stays readable through `toArray()`, `get()` and array access.
 */
final class UnknownEvent extends Event
{
}
