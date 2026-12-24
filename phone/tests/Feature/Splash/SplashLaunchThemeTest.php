<?php

namespace Tests\Feature\Splash;

use Illuminate\Support\Facades\File;
use S2BR\MobileSplashscreen\Commands\PreCompileCommand;
use Tests\TestCase;

/**
 * the system's own launch screen is the curtain's color in light and in dark mode. The plugin patched only the
 * light theme; a phone in dark mode reads the night theme and kept the system's gray.
 */
class SplashLaunchThemeTest extends TestCase
{
    public function test_light_and_night_themes_take_the_curtain_colors(): void
    {
        $dir = sys_get_temp_dir().'/splash-theme-'.uniqid();
        $theme = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n<resources>\n    <style name=\"Theme.AndroidPHP\" parent=\"Theme.MaterialComponents.DayNight.DarkActionBar\">\n        <item name=\"colorPrimary\">#FFFFFFFF</item>\n    </style>\n</resources>\n";
        foreach (['values', 'values-night'] as $v) {
            File::ensureDirectoryExists("{$dir}/app/src/main/res/{$v}");
            File::put("{$dir}/app/src/main/res/{$v}/themes.xml", $theme);
        }
        $command = new class($dir) extends PreCompileCommand
        {
            public function __construct(private string $dir)
            {
                parent::__construct();
            }

            protected function buildPath(): string
            {
                return $this->dir;
            }

            public function info($string, $verbosity = null): void {}

            public function apply(array $config): void
            {
                $this->modifyAndroidTheme($config);
            }
        };
        try {
            $command->apply(config('mobile-splashscreen'));
            $light = File::get("{$dir}/app/src/main/res/values/themes.xml");
            $night = File::get("{$dir}/app/src/main/res/values-night/themes.xml");
            $curtain = config('mobile-splashscreen.theme.dark.background.color');
            $this->assertStringContainsString('<item name="android:windowSplashScreenBackground">'.strtoupper(config('mobile-splashscreen.launch_color')).'</item>', $light);
            $this->assertStringContainsString('<item name="android:windowSplashScreenBackground">'.strtoupper($curtain).'</item>', $night);
            $this->assertNotSame(config('mobile-splashscreen.launch_color'), $curtain);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
