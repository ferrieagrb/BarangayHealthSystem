# Barangay Health System responsive UI audit

The audit covered the public portal and the Citizen, BHW, Admin, and Superadmin interfaces. The changes address controls and data that were clipped, hard to read, or difficult to reach by keyboard. They build on the existing Blade layouts and the blue, teal, and neutral design tokens.

## Findings and changes

| Priority | Area | Finding | Fix |
| --- | --- | --- | --- |
| High | Citizen dashboard | The centered moving navigation clipped section links at 320–430px. An off-screen link could still receive focus. | All four links fit in a two-column grid on narrow screens and a four-column row where space allows. Section links retain their active state, URL fragment, and keyboard navigation. |
| High | BHW citizen details | The diagnosis initializer referred to an undeclared form and threw a browser error. | The script looks up the form explicitly and tolerates an absent medicine chooser. The existing form submission path still applies. |
| High | BHW and Admin archives | Tables extended past their cards around tablet widths and the right-hand columns were clipped. | The archive card scrolls independently and has a visible, labelled keyboard focus target. |
| High | BHW reports | At 915px and 1024px, the sidebar reduced the space available to filters and previews. Some controls and record columns were clipped. | Report filters respond to the width of their own container. Wide tables use labelled, keyboard-scrollable regions. The report print styles keep those regions expanded. |
| Medium | Public announcements | A fixed 320px grid minimum pushed announcement cards past the viewport at 320px. Long category and date labels competed for the same row. | Card and gallery tracks shrink to the available width. Category and date labels can wrap. |
| Medium | Shared and public navigation | Mobile hamburger icons depended on an external icon font. With the font unavailable, the controls appeared empty. The open public menu could obscure controls reached by Tab. | The hamburger uses a shared CSS icon. The public button stays on the right and the menu dismisses when focus moves outside the header. |
| Medium | Citizen announcements | The autoplaying carousel lacked a persistent pause control. Inactive slide links could receive focus. | The carousel has Pause and Play, exposes the current slide to keyboard users, and honours reduced motion in autoplay, manual movement, and section scrolling. |
| Medium | Public actions and sign-in verification | White labels on the existing teal and success green had contrast ratios of 3.74:1 and 3.30:1 against those colours. Some verification text was below 4.5:1 on light backgrounds, and the code field suppressed its focus outline. | The existing action tokens now use darker shades. Verification helper text uses a shared darker colour, and the focused code field has a visible outline. White text on the new teal and green measures 5.47:1 and 5.02:1. |
| High | Dark mode | Diagnosis summaries, analytics periods, status filter icons, no-photo labels, and the Superadmin avatar had insufficient contrast. Dark-mode heading colours also affected the light referral preview. | Those controls use the shared theme tokens for their surfaces and ink. The referral preview uses its document colours on its light paper surface. |

The reflow, target-size, focus visibility, and pause checks were based on the applicable WCAG 2.2 criteria. [Reflow](https://www.w3.org/WAI/WCAG22/Understanding/reflow.html) · [Target size](https://www.w3.org/WAI/WCAG22/Understanding/target-size-minimum.html) · [Focus not obscured](https://www.w3.org/WAI/WCAG22/Understanding/focus-not-obscured-minimum.html) · [Pause, stop, hide](https://www.w3.org/WAI/WCAG22/Understanding/pause-stop-hide.html)

## Google Stitch and shared design conventions

The existing Public View and BHEAMS Mobile UI Refinement projects provided references for the header and role layouts. The Stitch edit for the Citizen Portal proposed a visible two-by-two section grid with 44px tap targets and an active state at 320px. The implementation applies that treatment to the portal's four existing links and uses the existing cards, colour palette, and Blade templates. [BHEAMS Mobile UI Refinement](https://stitch.withgoogle.com/projects/12686016761375152756) · [Public View UI Enhancement](https://stitch.withgoogle.com/projects/7250729285237847050)

Shared appearance colours still come from `theme.css`. `action-controls.css` defines the primary, secondary, success, danger, and reset action colours and now supplies the menu icon. `typography.css` supplies authenticated text sizes. Public pages use the teal tokens in `citizenhome.css`. The BHW report and Archive changes keep their existing table markup and use a scroll region where the available content width is narrower than the table.

## Review coverage

| Role or entry point | Rendered areas reviewed |
| --- | --- |
| Public and sign-in | Homepage, calendar, announcement listing and detail, contact directory, QR scanner, sign-in, forgot and reset password, sign-in verification and review, and the 404 page. |
| Citizen | Dashboard and section links, calendar, announcements and detail, electronic health card, settings, password confirmation, and forced password change. The legacy vaccination link leads to the existing health information section. |
| BHW | Dashboard, analytics, citizen list and record review, registration, clinical details, health records, electronic card, reports, supplies, families, calendar, announcements, logs, archives, referrals, QR checker, and settings. |
| Admin | Dashboard, analytics, demographics, logs, archives, inventory, user management, permissions, and settings. |
| Superadmin | Dashboard, system analytics, connections, users and user creation, audit logs, system settings, and account settings. |

The layout matrix combines responses rendered through Laravel routes with saved-role Blade fixtures. It includes light and dark appearance states, selected larger-text settings, empty states, populated announcements and record lists, and the installed calendar and chart assets. Test records were used in place of resident data. External requests were blocked in the layout capture, so some screenshots use fallback fonts and omit decorative font icons.

## Changed components

- **Shared navigation and actions** `action-controls.css`, `button-action-assets.blade.php`, `templates/partials/mobile-menu-button.blade.php`, and `templates/layout.blade.php`.
- **Public portal and verification** `public/partials/header.blade.php`, `header-inline-1.js`, `citizenhome.css`, `public-home.css`, `citizenann.css`, and `verification.css`.
- **Citizen portal** `templates/citizen.blade.php`, `citizen/dashboard.blade.php`, and `citizen/dashboard-inline-1.js`.
- **Staff records and reports** `archive/index.blade.php`, `admin/record-pages.css`, `bhw/reports.blade.php`, `bhw-mobile.js`, and `bhw/citizendetails-inline-3.js`.
- **Role theme colours** `theme.css`, `dashboard-diagnosis.css`, `bhw/analytics.blade.php`, `bhw/citizen.css`, and `superadmin/shared-ui.css`.
- **Regression tests** `CitizenInventoryAccessTest.php`, `appearance.cjs`, and `dashboard-diagnosis-init.cjs`. Tests use the visible select picker where present and check that removed stock update requests receive HTTP 405 while supported stock actions still return HTTP 403 for citizens.

## Screenshot comparisons

| Screen | Before | After |
| --- | --- | --- |
| Citizen dashboard at 320px | [Clipped section links](test-cases/evidence/responsive-ui-audit/citizen-dashboard-320-before.png) | [Four visible section links](test-cases/evidence/responsive-ui-audit/citizen-dashboard-320-after.png) |
| Public announcements at 320px | [Card extends past the page edge](test-cases/evidence/responsive-ui-audit/public-announcements-320-before.png) | [Card fits within both gutters](test-cases/evidence/responsive-ui-audit/public-announcements-320-after.png) |

## Browser and regression results

Both browsers completed all 117 page and state fixtures at each viewport below. The checks found no unintended page overflow, clipped controls outside intentional scrolling regions, or uncaught JavaScript exceptions after the layouts settled.

| CSS viewport | Chrome | Edge |
| --- | ---: | ---: |
| 320 × 680 | 117/117 | 117/117 |
| 375 × 812 | 117/117 | 117/117 |
| 430 × 932 | 117/117 | 117/117 |
| 768 × 1024 | 117/117 | 117/117 |
| 1024 × 768 | 117/117 | 117/117 |
| 1280 × 800 | 117/117 | 117/117 |
| 1366 × 768 | 117/117 | 117/117 |
| 1440 × 900 | 117/117 | 117/117 |
| 1920 × 1080 | 117/117 | 117/117 |
| 2560 × 1440 | 117/117 | 117/117 |
| 740 × 360 landscape | 117/117 | 117/117 |
| 915 × 412 landscape | 117/117 | 117/117 |

Edge also checked 16 selected public, Citizen, BHW, Admin, and Superadmin screens at each of 1093 × 614, 683 × 384, and 320 × 200, with a 1.25 device pixel ratio. These represent reduced CSS viewport space under scaling and zoom.

- Playwright interaction checks covered keyboard dismissal and focus return for role menus, public menu focus and dismissal, the public calendar's event dialog, all four Citizen section links, announcement pause and reduced motion, BHW and Admin archive scrolling, sign-in code input, and BHW diagnosis form initialization.
- The Edge appearance run completed 300 checks across 46 fixture pages at 390px, 768px, and 1440px. It checked theme and text-size previews, cancellation, the Save request, and sampled dark-mode text contrast. It reported zero contrast failures after the fixes.
- Browser regression checks covered BHW citizen filters, AJAX search and record return navigation, chart and heatmap initialization, privacy gaps, and chart fallbacks. The heatmap test also exercised pan, zoom, and layout resizing.
- PHPUnit passed 306 tests and 4,275 assertions, including role access, sign-in confirmation, password reset, appearance settings, referrals, vaccine eligibility, supply movement, and report PDF rendering and export. After the final theme changes, 48 related PHP tests passed again. The Vite production build and whitespace checks passed.

## Verification limits

Browser checks used Windows Chrome and Edge and isolated data. CSS viewport equivalents and an emulated device pixel ratio exercised scaling behaviour. Windows OS scaling, Firefox, physical mobile devices, and live production integrations were outside the verified coverage. Camera permissions, delivery of real email and push notifications, live map tiles, and all combinations of data, permissions, dialogs, and assistive technology still require device or integration testing. The accessibility checks cover the interactions and colours listed above.
