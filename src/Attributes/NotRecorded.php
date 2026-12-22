<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final class NotRecorded {}
