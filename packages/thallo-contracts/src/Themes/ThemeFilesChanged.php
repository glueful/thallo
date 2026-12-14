<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

use Glueful\Events\Contracts\BaseEvent;

/**
 * Somebody changed which themes the site has. Dispatched once the change is made; what visitors see may be
 * the same as before ({@see \Thallo\Contracts\Settings\ThemeChanged} says when it is not).
 */
final class ThemeFilesChanged extends BaseEvent
{
    /**
     * @param 'installed'|'duplicated'|'replaced'|'restored'|'deleted' $action
     * @param ?string $userUuid null: from a terminal
     * @param ?string $source the theme it is a copy of
     * @param list<string> $liveOn the workspaces that use it from now on, by uuid; '' on a single site
     */
    public function __construct(
        public readonly string $action,
        public readonly string $theme,
        public readonly ?string $userUuid,
        public readonly ?string $source = null,
        public readonly array $liveOn = [],
    ) {
        parent::__construct();
    }
}
