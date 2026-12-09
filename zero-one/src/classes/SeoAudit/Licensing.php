<?php

declare(strict_types = 1);

namespace JohannSchopplich\SeoAudit;

use Kirby\Cms\App;
use Kirby\Exception\PermissionException;

final class Licensing
{
    public static function status(): string
    {
        if (App::instance()->plugin('zero/zero-one') === null) {
            throw new PermissionException(
                'This edition of Kirby SEO Audit is bundled exclusively with the Zero One Theme. For standalone use, please visit https://kirby.tools/seo-audit/buy'
            );
        }

        return 'active';
    }

    public static function dialog(): string
    {
        return '';
    }
}
