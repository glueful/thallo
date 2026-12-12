<?php

declare(strict_types=1);

namespace Thallo\Render\Themes\Check;

/** One thing found in a theme, and where. A problem refuses the theme; a notice does not. */
final class ThemeProblem
{
    /** @param ?string $missing the template that is needed and not there, where that is what was found */
    public function __construct(
        public readonly string $file,
        public readonly int $line,
        public readonly string $message,
        public readonly bool $refuses = true,
        public readonly ?string $missing = null,
    ) {
    }

    /** @return array{file:string,line:int,message:string,refuses:bool} */
    public function toArray(): array
    {
        return [
            'file' => $this->file,
            'line' => $this->line,
            'message' => $this->message,
            'refuses' => $this->refuses,
        ];
    }
}
