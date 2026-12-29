<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Dialogs are white with dark words in both looks (kit 0.56). */
class DialogColoursTest extends TestCase
{
    public function test_dialogs_get_the_light_value_of_every_colour_dark_mode_changes(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/theme.css');

        $dark = [...$this->names($css, '.dark'), ...$this->names($css, '.admin-theme[data-theme="dark"]')];
        $dialog = $this->names($css, '.dark.admin-theme .okjt-dialog');

        $this->assertNotEmpty($dark);
        $this->assertSame([], array_values(array_diff($dark, $dialog, ['--okjt-dialog-backdrop'])));
    }

    /** The theme clears it there, which left dark mode's Save black. */
    public function test_the_main_button_in_a_dialog_stays_yellow_in_dark_mode(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/theme.css');

        $this->assertContains('--okjt-control-fill', $this->names($css, '.dark.admin-theme .okjt-dialog'));
    }

    /** The colours one rule sets. */
    private function names(string $css, string $selector): array
    {
        $this->assertSame(1, preg_match('/^'.preg_quote($selector, '/').' \{([^}]*)\}/m', $css, $rule), $selector);
        preg_match_all('/(--(?:color|okjt)-[\w-]+):/', $rule[1], $names);

        return $names[1];
    }
}
