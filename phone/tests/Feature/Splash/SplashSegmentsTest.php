<?php

namespace Tests\Feature\Splash;

use S2BR\MobileSplashscreen\Concerns\GeneratesAndroidCode;
use Tests\TestCase;

/**
 * the start's animation in three named parts (Lottie markers entry, loop, exit): entry once, loop while the app is
 * not ready, exit, and only then the splash leaves. An animation without them plays as before (whole, looped).
 */
class SplashSegmentsTest extends TestCase
{
    private function kotlin(array $extra = []): string
    {
        $gen = new class
        {
            use GeneratesAndroidCode;

            public function build(array $config): string
            {
                return $this->buildAndroidSplashScreen($config, 'splash.lottie');
            }
        };

        return $gen->build($extra + [
            'content' => 'animation',
            'animation' => ['loop' => true, 'size' => 1.0, 'position' => 'center'],
            'background' => ['type' => 'color', 'color' => '#1D4ED8'],
            'progress_bar' => ['enabled' => false, 'color' => '#FFFFFF', 'direction' => 'ltr'],
            'theme' => ['mode' => 'light'],
            'transition_out' => ['type' => 'none', 'duration' => 0],
            'timing' => ['fade_in' => 0],
            'events' => [],
            'icon' => ['show' => false],
        ]);
    }

    public function test_an_animation_with_entry_loop_and_exit_plays_them_in_turn(): void
    {
        $k = $this->kotlin();
        $entry = strpos($k, 'LottieClipSpec.Marker("entry")');
        $loop = strpos($k, 'LottieClipSpec.Marker("loop")');
        $exit = strpos($k, 'LottieClipSpec.Marker("exit")');
        $this->assertNotFalse($entry);
        $this->assertTrue($entry < $loop && $loop < $exit, 'entry, then loop, then exit');
        // Marker (one part: its start to its end), never Markers("loop", "loop"): that runs from one start to the same start, no frames
        $this->assertStringNotContainsString('LottieClipSpec.Markers(', $k);
        // with the phone's animations removed, the closed curtain stands still until ready: no loop that never pauses
        $this->assertMatchesRegularExpression('/if \(splashAnimationsOff\) \{\s+\/\/[^\n]*\n\s+animatable\.snapTo\(composition = composition, progress = 1f\)\s+while \(!webViewReadyForSplash \|\| !appReady\) delay\(50\)/', $k);
        $this->assertStringContainsString('listOf("entry", "loop", "exit").all { composition!!.getMarker(it) != null }', $k);
        $this->assertMatchesRegularExpression('/while \(!webViewReadyForSplash \|\| !appReady\) \{\s+animatable\.animate\(composition = composition, clipSpec = LottieClipSpec\.Marker\("loop"\)/', $k);
        // it leaves only when its exit has played
        $this->assertStringContainsString('if (segmented) { if (!segmentsDone) return@LaunchedEffect }', $k);
        $this->assertStringContainsString('LaunchedEffect(webViewReadyForSplash, loopCount, segmentsDone)', $k);
    }

    public function test_an_animation_without_them_plays_as_before(): void
    {
        $k = $this->kotlin();
        $this->assertStringContainsString("} else if (resolvedLoop) {\n                while (!webViewReadyForSplash) {\n                    animatable.animate(composition = composition, iterations = 1)", $k);
    }

    public function test_the_loop_waits_for_the_web_app_s_own_ready_when_asked(): void
    {
        // found rebuilding the V1 demo: after the page loaded the app still checked the sign-in, behind a still splash
        $k = $this->kotlin(['wait_for_app' => 'window.__appReady === true']);
        $this->assertStringContainsString('var appReady by remember { mutableStateOf(false) }', $k);
        $this->assertStringContainsString('webRenderer?.webView?.evaluateJavascript("(function(){try{return !!(window.__appReady === true)}catch(e){return false}})()")', $k);
        $this->assertStringContainsString('while (!webViewReadyForSplash || !appReady) {', $k);
        $this->assertStringContainsString('System.currentTimeMillis() - asked < 6000', $k); // never waits forever
        // without it the page's load is enough, as before
        $this->assertStringContainsString('var appReady by remember { mutableStateOf(true) }', $this->kotlin([]));
        $this->assertStringNotContainsString('evaluateJavascript("(function(){try', $this->kotlin([]));
    }

    public function test_a_three_part_animation_says_it_is_done_though_it_loops(): void
    {
        // found rebuilding the V1 demo: a looping animation never sent SplashscreenCompleted, so the web's opening waited
        // out its 2.5 s fallback behind the pressed button
        $this->assertStringContainsString('if (resolvedOnComplete || segmented) {', $this->kotlin(['events' => ['on_complete' => true]]));
        $this->assertStringContainsString('if (resolvedOnComplete) {', $this->kotlin(['events' => ['on_complete' => false]]));
        // and the web view hears it at once, not only through the event's round trip
        $k = $this->kotlin();
        $this->assertStringContainsString('evaluateJavascript("window.__nativeSplashGone=true;window.dispatchEvent(new Event(\'native-splash-gone\'))", null)', $k);
        $this->assertLessThan(strpos($k, '            showSplash = false'), strpos($k, 'window.__nativeSplashGone=true'));
    }
}
