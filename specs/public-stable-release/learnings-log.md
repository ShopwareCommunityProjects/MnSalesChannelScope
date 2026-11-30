# Learning candidates: FEAT-0001
Raw log written during /build. Reviewed by /retro. Not read by other features.

| When | Task | Source | Observation |
|---|---|---|---|
| 2026-11-30 | T1 | implementer surprise | dockware/shopware:6.7.16.0 has no vendor/bin/phpunit; install phpunit ^11.5 into a scratch dir in the container. CLAUDE.md's unit command assumes a shop with dev deps. |
| 2026-11-30 | T1 | implementer surprise | dockware unpacks shopware.tar.zst at start: wait for vendor/shopware/core (~1 min) before running anything. |
| 2026-11-30 | T1 | implementer surprise | macOS tar copies AppleDouble ._* files; PHPUnit warns (failOnWarning). Use COPYFILE_DISABLE=1 tar --no-xattrs. |
| 2026-11-30 | T1 | implementer surprise | phpunit.xml.dist integration suite fails ("directory not found") until tests/Integration exists (T3); T5 must not run it before. |
