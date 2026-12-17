# MikroTik Lite Experimental Build Changelog

Date: 2026-05-14
Branch: `mikrotik-lite-multi-isp-exp`

## Overview

This changelog tracks the v1.2.1 experimental MikroTik Lite multi-ISP build changes and patches that were implemented from the archive documentation.

## 2026-12-17 - 0.2.1-b1.5 Egress Identity Validation

Reference: `REF-CODELOAD-20261217-MIKROTIK-LITE-0-2-1-B1-5-EGRESS-IDENTITY`

### Why

- RouterOS database snapshot: from 2026-12-11 14:30 +08:00 no `isp1` run exited through Converge. 129 runs that went out through PLDT were recorded as healthy Converge results. The unique-egress collision check caught only part of them because it cannot tell which profile owns an IP, and it blames whichever profile tests second.
- During the 2026-12-17 wired outage, both profiles failed over to SmartLTE. Smart's public IP changed between runs, so the collision check missed most of those runs.

### Summary

- Added per-profile expected egress identity:
  - `SPEEDTEST_LITE_ISP<n>_EXPECTED_ASNS` (comma list, `AS` prefix optional), authoritative when the ASN resolves.
  - `SPEEDTEST_LITE_ISP<n>_EXPECTED_PROVIDERS` (comma list, case-insensitive match on Ookla's provider name), used when no ASN verdict is available.
- Added ASN lookup through Team Cymru DNS (`SPEEDTEST_LITE_ASN_LOOKUP`, default `true`), with reuse of an ASN already recorded for the same IP (`SPEEDTEST_LITE_ASN_REUSE_HOURS`, default `24`). A failed lookup never fails a run by itself.
- Records egress evidence (IP, provider, ASN, AS name, verdict) on every profile result under `data.speedtest_lite.egress`.
- Runs that exit through the wrong network are marked failed as `asn_mismatch` or `provider_mismatch`; they appear as `Not measured` on charts and as `Wrong ISP path` in Last Results.
- Kept the unique-egress collision check as the fallback for profiles without an expected identity.
- `speedtest-lite:validate-isp-profiles` now prints each profile's expected identity and latest observed IP, provider and ASN.
- Added Pest coverage for steady-state failover, stale-window misattribution, LTE failover with changing IPs, lookup outage, disabled lookup and ASN reuse.

### Upgrade Notes

- Existing installs keep their `/config/.env`; add `SPEEDTEST_LITE_ASN_LOOKUP` and the per-profile `_EXPECTED_ASNS` / `_EXPECTED_PROVIDERS` lines by hand. Profiles without them behave as before.
- The ASN lookup sends each run's public egress IP to Team Cymru. Set `SPEEDTEST_LITE_ASN_LOOKUP=false` to rely on provider names only.

### Planned Image Tag

- `rvncore/speedtest-tracker:0.2.1-b1.5-<source-sha>-mikrotik-lite-multi-isp-arm64`

## 2026-06-09 - 0.2.0-b1.4 Profile-Split Dashboard Charts

Reference: `REF-CODELOAD-20260609-MIKROTIK-LITE-0-2-0-B1-4-PROFILE-CHART-SPLIT`

### Summary

- Changed `All profiles` dashboard charts from merged metric lines to separate ISP profile datasets.
- Added stable automatic profile colors so CNVG/PLDT/etc. can be visually distinguished on the same chart.
- Kept single-profile chart views on the existing metric color scheme with average lines.
- Changed not-measured markers to be profile-specific in `All profiles` mode.
- Hides the global average line in `All profiles` mode to reduce chart clutter.

### Planned Image Tag

- `rvncore/speedtest-tracker:0.2.0-b1.4-<source-sha>-mikrotik-lite-multi-isp-arm64`

## 2026-06-09 - 0.2.0-b1.3 Chart Downtime Markers

Reference: `REF-CODELOAD-20260609-MIKROTIK-LITE-0-2-0-B1-3-CHART-DOWNTIME`

### Summary

- Added chart-level `Not measured` markers for unique-egress failed rows.
- Reuses the existing dashboard charts rather than replacing the graph surface.
- Keeps failed/failover speedtest payloads out of measured speed, latency, jitter, and average lines.
- Adds amber overlay markers so week/month views can show invalid ISP cycles clearly.

### Planned Image Tag

- `rvncore/speedtest-tracker:0.2.0-b1.3-<source-sha>-mikrotik-lite-multi-isp-arm64`

## 2026-06-08 - 0.2.0-b1.2 Unique Egress Validation

Reference: `REF-CODELOAD-20260608-MIKROTIK-LITE-0-2-0-B1-2-UNIQUE-EGRESS`

### Summary

- Added optional unique-egress validation for dynamic residential ISP public IPs.
- Detects when a profile exits through the same external IP as another enabled profile within the configured recent window.
- Reclassifies the current run as failed when this collision is detected, so speed metrics do not treat failover traffic as the intended ISP path.
- Adds external IP display to the guest Last Results profile card.
- Shows unique-egress collisions as downtime/failover in Last Results.

### Planned Image Tag

- `rvncore/speedtest-tracker:0.2.0-b1.2-<source-sha>-mikrotik-lite-multi-isp-arm64`

### Validation

- RouterOS overnight observation passed with unique-egress validation active.
- CNVG and PLDT remained on distinct external IPs through the observed schedule window.
- Existing deployments must add the new unique-egress env values to RouterOS envlist or persistent `/config/.env`, then restart.

## 2026-06-08 - 0.2.0-b1.1 Guest UI Feedback Patch

Reference: `REF-CODELOAD-20260608-MIKROTIK-LITE-0-2-0-B1-1-UI-FEEDBACK`

### Summary

- Incorporated RouterOS guest-dashboard feedback from the first `0.2.0-b1.0` test container.
- Changed latest results to use one section header, with one row per ISP profile.
- Added an ISP Profile card to each latest-result row.
- Replaced independent per-chart range dropdowns with one shared guest dashboard chart range selector.
- Changing ISP/profile no longer resets the selected chart range.

### Planned Image Tag

- `rvncore/speedtest-tracker:0.2.0-b1.1-<source-sha>-mikrotik-lite-multi-isp-arm64`

## 2026-06-08 - 0.2.0-b1.0 Guest Multi-ISP UI

Reference: `REF-CODELOAD-20260608-MIKROTIK-LITE-0-2-0-B1-0-UI`

### Summary

- Started the `0.2.0` feature line after accepting `0.1.1-b1.9` as stable.
- Added dynamic latest-result sections per configured or detected ISP profile.
- Added a guest dashboard ISP/profile selector above metrics.
- Updated all guest metric chart widgets to honor the selected ISP profile.
- Added fixed chart ranges for 1 hour, 6 hours, 12 hours, 24 hours, week, month, and year.

### Planned Image Tag

- `rvncore/speedtest-tracker:0.2.0-b1.0-mikrotik-lite-multi-isp-arm64`
- `rvncore/speedtest-tracker:0.2.0-b1.0-<source-sha>-mikrotik-lite-multi-isp-arm64`

### Deferred

- Custom date range selector.
- Logged-in dashboard parity where useful.
- Results table profile columns and filters.
- Lite-build-aware version indicator.

## 2026-05-29 - b1.9 Patch Candidate

Reference: `REF-CODELOAD-20260529-MIKROTIK-LITE-B1-9-PATCH`

### Summary

- Started b1.9 after b1.8 was assigned to the upstream v1.14.3 baseline observation build.
- Changed the bundled MikroTik Lite default profile schedules to the calmer RouterOS-validated stagger.
- Kept CVE/APK remediation as b1.9 candidate work, to be tested with SHA-specific image tags before promotion.

### Changed

- `SPEEDTEST_LITE_ISP1_CRON` default:
  - `0,30 * * * *`
- `SPEEDTEST_LITE_ISP2_CRON` default:
  - `15,45 * * * *`

### Notes

- The runtime remains configurable through RouterOS envlists or `/config/.env`.
- Existing deployments with explicit envlist values are not forced to adopt these defaults.

## 2026-06-08 - b1.9 Promotion Closeout

Reference: `REF-CODELOAD-20260608-MIKROTIK-LITE-B1-9-CLOSEOUT`

### Summary

- Accepted b1.9 as the promoted RouterOS build after extended stable runtime.
- Confirmed official RouterOS naming:
  - container: `app-speed`
  - root directory: `usb1-part1/apps/speedtest/app-speedtest/root`
  - envlist: `env-app-speed`
  - mountlist: `mount-app-speed`
  - interface: `veth-app-speed`
- Promoted Docker Hub convenience tags to the validated b1.9 image.
- Added public standalone repository publishing guidance.

### Cleanup

- Stale b1.4, b1.6, b1.7 SHA-test, and b1.9 SHA-test RouterOS roots were removed during operational cleanup.
- b1.8 was retained temporarily as a local rollback and can now be removed when local rollback is no longer needed.

## Summary

- Added multi-ISP profile support for Speedtest Tracker Lite.
- Added branch-specific Docker build files under `docker/mikrotik-lite/`.
- Added source-IP binding validation and profile-aware scheduling.
- Patched the Ookla speedtest job to support configurable bind option (`--ip` / `--interface`).
- Added result metadata columns for ISP profile tagging.

## Added

- `docker/mikrotik-lite/Dockerfile.mikrotik-lite`
- `docker/mikrotik-lite/entrypoint.sh`
- `docker/mikrotik-lite/.env.mikrotik-lite`
- `docker/mikrotik-lite/nginx.conf`
- `docker/mikrotik-lite/php-fpm.conf`
- `config/speedtest-lite.php`
- `app/Support/SpeedtestLite/IspProfile.php`
- `app/Support/SpeedtestLite/IspProfiles.php`
- `app/Console/Commands/ValidateIspProfiles.php`
- `app/Console/Commands/RunIspProfileSpeedtest.php`
- `database/migrations/2026_05_14_000001_add_isp_profile_columns_to_results_table.php`

## Changed

- `routes/console.php`
  - Added multi-ISP schedule registration for enabled ISP profiles.
  - Preserved existing upstream maintenance and pruning schedules.

- `app/Jobs/Ookla/RunSpeedtestJob.php`
  - Replaced hardcoded `--interface` binding with configurable bind option.
  - Added fallback validation for `--interface` / `--ip`.

## Notes

- The experimental build is intentionally isolated from the existing `docker/8.4/` build configuration.
- Build the experimental image explicitly from `docker/mikrotik-lite/Dockerfile.mikrotik-lite` to avoid conflicts.
- This changelog is based on `speedtest-tracker-mikrotik-lite-change-archive-v1.2-multi-isp-experimental.md`.

## 2026-05-14T17:30Z — `REF-20260514-01`

### Summary

- Appended an update marker for added Docker config files, preserving the original changelog contents.
- Added a reference ID for tracking update history.

### Notes

- The archive documentation file was renamed after the original entry and is now `speedtest-tracker-mikrotik-lite-change-archive-v1.2.1-multi-isp-experimental.md`.
- Future updates should append new sections with unique timestamped reference IDs.

## 2026-05-15 - RouterOS Runtime Validation and Timeout Hardening

Reference: `REF-CODELOAD-20260515-MIKROTIK-LITE-ROUTEROS-RUNTIME-VALIDATION`

### Summary

- Validated the experimental image on MikroTik hAP ax3 RouterOS containers.
- Confirmed one container can see multiple VETH source IPs and run profile-specific speedtests.
- Automatic scheduled CNVG and PLDT profile runs completed after runtime stabilization and memory adjustment.
- Added timeout hardening for slower RouterOS speedtest execution.
- Established image version/build tagging convention.

### Runtime Findings

- Deployment namespace: `rvncore/speedtest-tracker`.
- Current RouterOS-pulled tag: `rvncore/speedtest-tracker:multi-isp-exp-arm64`.
- RouterOS VETH interface appeared inside the container as `veth-app-speedt`, not `eth0`.
- `SPEEDTEST_LITE_BIND_INTERFACE` must match the in-container interface name.
- CNVG profile `192.168.99.250` validated as visible.
- PLDT profile `192.168.99.251` validated as visible.
- Manual `isp1` and `isp2` profile runs completed and tagged results.
- Automatic scheduler completed:
  - CNVG result `#7` at `2026-05-14 19:00:02`.
  - PLDT result `#8` at `2026-05-14 19:07:02`.
- Increasing `memory-high` from `128M` to `160M` may have resolved early automatic-run failures that left `waiting` rows.

### Changed

- `routes/console.php`
  - Removed unsupported scheduler-level `->timeout(300)` after build `b1.0` failed on RouterOS with `Method Illuminate\Console\Scheduling\Event::timeout does not exist`.

- `app/Jobs/Ookla/RunSpeedtestJob.php`
  - Raised job timeout from `120` to `300` seconds.
  - Added Symfony process timeout of `300` seconds.
  - Added bind option/value logging for validation troubleshooting.

### Image Versioning

- Use SemVer-style image versions plus `bX.Y` build suffixes.
- Increment build major `X` for significant build/release-line changes; increment build minor `Y` for smaller rebuilds of the same line.
- Preferred immutable tag format:
  - `rvncore/speedtest-tracker:<version>-b<X.Y>-mikrotik-lite-multi-isp-arm64`
- Convenience tags:
  - `rvncore/speedtest-tracker:<version>-mikrotik-lite-multi-isp-arm64`
  - `rvncore/speedtest-tracker:multi-isp-exp-arm64`
- Corrected timeout-hardened patch build should be tagged as:
  - `rvncore/speedtest-tracker:0.1.1-b1.1-mikrotik-lite-multi-isp-arm64`
  - `rvncore/speedtest-tracker:0.1.1-mikrotik-lite-multi-isp-arm64`
  - `rvncore/speedtest-tracker:multi-isp-exp-arm64`
  - `rvncore/speedtest-tracker:latest`

### Remaining

- Confirm external/public IP or ISP differs per profile.
- Decide when to deploy the timeout-hardened `0.1.1` image to RouterOS.
- Clean or mark abandoned early `waiting` rows after validation is complete.

## 2026-05-19 - Build b1.2 Vite Manifest Fix

Reference: `REF-CODELOAD-20260519-MIKROTIK-LITE-B1-2-VITE-MANIFEST-FIX`

### Summary

- Investigated web UI `500 Internal Server Error` after corrected scheduler build booted on RouterOS.
- RouterOS container logs showed `Illuminate\Foundation\ViteManifestNotFoundException`.
- Root cause was missing `/var/www/html/public/build/manifest.json` in the MikroTik Lite image.
- Added frontend asset compilation to the builder stage:
  - install `nodejs` and `npm`
  - run `npm ci --no-audit --no-fund`
  - run `npm run build`
  - remove `node_modules` before runtime copy

### Image Status

- `0.1.1-b1.0`: broken by unsupported scheduler `Event::timeout`.
- `0.1.1-b1.1`: scheduler boot fixed, but web UI broken because Vite production assets are missing.
- `0.1.1-b1.2`: then-current corrected local build with Vite production assets included.

### Validation

- ARM64 Docker build completed.
- Vite build output includes `public/build/manifest.json`.
- Local smoke test confirmed the manifest exists in the image.
- Local smoke test confirmed `speedtest-lite:run-isp-profile` and `speedtest-lite:validate-isp-profiles` remain available.

## 2026-05-19 - Build b1.3 Scheduler Lock

Reference: `REF-CODELOAD-20260519-MIKROTIK-LITE-B1-3-SCHEDULER-LOCK`

### Summary

- Added `/tmp/run-scheduler-once.sh` generation inside the entrypoint.
- The wrapper uses a lock directory at `/tmp/speedtest-lite-schedule-run.lock`.
- If a previous scheduler pass is active, the next cron tick logs:
  - `NOTICE: previous schedule:run is still active; skipping this tick.`
- This is intended to reduce memory/process contention when Ookla runs take longer than one minute.

### Image Status

- `0.1.1-b1.3`: then-current corrected local build with scheduler overlap protection and Vite production assets.

### Validation

- ARM64 Docker build completed.
- Local smoke test confirmed the scheduler wrapper exists in `/usr/local/bin/entrypoint.sh`.
- Local smoke test confirmed `/var/www/html/public/build/manifest.json` exists.
- Local smoke test confirmed `speedtest-lite:run-isp-profile` and `speedtest-lite:validate-isp-profiles` remain available.

## 2026-05-19 - Build b1.4 Runtime Stabilization

Reference: `REF-CODELOAD-20260519-MIKROTIK-LITE-B1-4-RUNTIME-STABILITY`

### Summary

- Added stale-lock recovery to `/tmp/run-scheduler-once.sh`.
- The wrapper now clears dead or zombie scheduler lock holders before starting a new scheduler pass.
- Increased PHP-FPM `pm.max_children` from `1` to `2` to reduce admin/dashboard stalls caused by a single blocked worker.

### Image Status

- `0.1.1-b1.4`: current corrected local build.

### Validation

- ARM64 Docker build completed.
- Current local image ID: `sha256:dd881fa2ce28e3f48c1426c2a055009fa0d97dc98360a7267e0a661003805d80`.
- Local smoke test confirmed:
  - `pm.max_children = 2`
  - stale-lock recovery is present in `/usr/local/bin/entrypoint.sh`
  - `/var/www/html/public/build/manifest.json` exists
  - `speedtest-lite:run-isp-profile` and `speedtest-lite:validate-isp-profiles` remain available

## 2026-05-24 - b1.4 RouterOS Validation and Cleanup

Reference: `REF-CODELOAD-20260524-MIKROTIK-LITE-B1-4-VALIDATION-CLEANUP`

### Summary

- Confirmed b1.4 running on RouterOS after operational naming cleanup.
- Active RouterOS object names:
  - container: `app-speed`
  - interface: `veth-app-speed`
  - envlist: `env-app-speed`
  - mountlist: `mount-app-speed`
- Kept existing persistent `/config` mount to preserve SQLite history.

### Validation

- `ip a` showed `veth-app-speed` with:
  - `192.168.99.249`
  - `192.168.99.250`
  - `192.168.99.251`
- `speedtest-lite:validate-isp-profiles` confirmed both profile source IPs visible.
- `schedule:list` confirmed:
  - `isp1`: `0,20,40 * * * *`
  - `isp2`: `10,30,50 * * * *`
- Timezone config confirmed:
  - `APP_TIMEZONE=UTC`
  - `DISPLAY_TIMEZONE=Asia/Manila`

### SQLite Cleanup

- Removed 136 old untagged abandoned `waiting` rows.
- Preserved tagged profile rows:
  - `isp1` completed and failed rows
  - `isp2` completed rows

### Planned b1.5 Patch Items

- Remove PHP-FPM pool setting `php_admin_value[opcache.enable_cli] = 1`.
- Keep `php_admin_value[opcache.enable] = 1`.
- Add configurable GitHub latest-version behavior for MikroTik Lite:
  - disable by default
  - target `rvncore/speedtest-tracker` if enabled

## 2026-05-27 - b1.5 Failed Baseline and b1.6 Corrected Baseline

Reference: `REF-CODELOAD-20260527-MIKROTIK-LITE-B1-6-BASELINE`

### b1.5 Status

- Image tag: `rvncore/speedtest-tracker:0.1.1-b1.5-mikrotik-lite-multi-isp-arm64`
- Source baseline: upstream v1.14.2 merge commit `cd4d5db`
- Status: failed immutable test image; do not deploy or promote.
- Failure observed on RouterOS:
  - `execvpe /usr/local/bin/entrypoint.sh: No such file or directory`
- Cause:
  - Linux runtime files were copied into the image with CRLF line endings after a Windows checkout/merge workflow.
  - The entrypoint shebang effectively referenced `/bin/bash\r`.
  - `.env.mikrotik-lite` also required LF enforcement to avoid CRLF in env values.

### b1.6 Status

- Image tag: `rvncore/speedtest-tracker:0.1.1-b1.6-mikrotik-lite-multi-isp-arm64`
- Source commit: `6bedd64`
- Local image ID observed during validation:
  - `sha256:8f7983d6c3da29e9a5cd3c3c50c3c2dd65b962e0b6a4526e28eb3adac3e8c3d6`
- Status: corrected baseline candidate; RouterOS overnight validation clean.

### Fixes

- Added `.gitattributes` rules for LF-normalized MikroTik Lite runtime files.
- Normalized the working-tree runtime files to LF before rebuilding.
- Reloaded the generated Laravel `APP_KEY` before config caching so a blank template `APP_KEY=` export cannot persist into Laravel's cached config.

### Validation

- Local Docker validation:
  - default entrypoint started successfully
  - package discovery, migrations, cache generation completed
  - Vite manifest existed
  - schedule list rendered
  - HTTP returned `302` then `200 OK`
- RouterOS validation:
  - b1.6 ran cleanly overnight
  - no stale `schedule:run` or speedtest process observed after a run completed
  - nginx and PHP-FPM remained active
  - dashboard HTTP check returned `200 OK`
  - profile results continued completing

### Planned b1.7 Patch Items

- Add a 5-minute scheduler startup grace window.
- Remove or relocate the OPcache CLI setting that causes startup warnings.
- Keep upstream Speedtest Tracker version checks unchanged.
- Track Lite-build-aware version checking as future feature work.

## 2026-05-27 - b1.7 Runtime Stabilization

Reference: `REF-CODELOAD-20260527-MIKROTIK-LITE-B1-7-RUNTIME-STABILIZATION`

### Changes

- Added configurable scheduler startup grace:
  - `MIKROTIK_SCHEDULER_STARTUP_GRACE_SECONDS=300`
- The generated `/tmp/run-scheduler-once.sh` wrapper skips scheduler execution while the container is inside the grace window.
- Removed PHP-FPM pool-level OPcache enablement settings that caused startup warnings:
  - `php_admin_value[opcache.enable] = 1`
  - `php_admin_value[opcache.enable_cli] = 1`
- OPcache remains available through the PHP image defaults.

### Notes

- Upstream Speedtest Tracker version checks remain unchanged.
- A separate Lite-build-aware version check is deferred to a future feature line.
