# Bootbox's copy of s2br/nativephp-mobile-splashscreen

From v1.4.0 (MIT, LICENSE.md kept), without its example animations. Installed into `vendor/` as a copy (P131: no
symlinks; the APK does not bundle them). Bootbox's changes, both P132:

1. **Three-part animations (Android).** When the Lottie file has the markers `entry`, `loop` and `exit`, the splash plays
   `entry` once, `loop` while the app is not ready, then `exit`, and is dismissed after the exit
   (`src/Concerns/GeneratesAndroidCode.php`). Each part is `LottieClipSpec.Marker(name)`, its start to its end;
   `Markers(name, name)` would run from one start to the same start: no frames. An animation without the markers plays
   as before. iOS is unchanged (it plays the whole animation): it cannot be built or tested here.
2. **The launch colour in dark mode.** The system's launch screen is coloured in the night themes too
   (`values-night`, `values-night-v31`), with the dark background's colour (`src/Commands/PreCompileCommand.php`).
   Before, a phone in dark mode showed the system's grey.
3. **Reduced motion (Android).** With the phone's animations removed (animator scale 0), Lottie's animate ends at
   once, so a loop would run without pausing. The three-part splash then stands still on its last frame (the closed
   curtain) until the app is ready; a whole animation pauses between plays.

Tests: `mobile/tests/Feature/Splash/`. Offered upstream only with the owner's OK.
