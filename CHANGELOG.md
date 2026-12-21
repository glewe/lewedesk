# Changelog

All notable changes of LeweDesk. The newest version is first.

## 1.1.7 (2026-12-21)

Feature and bugfix release.

### Features

- Add email verification for self-registered accounts (`verify_email` setting); new accounts confirm their address via an emailed link before they can log in
- Add blocking of Tor exit nodes for API requests (`block_tor` setting); the Tor Project exit list is downloaded daily and cached

### Bug fixes

- Fix `allow_registration` being reset to `true` by the database import

## 1.1.6 (2026-12-17)

Improvement and bugfix release.

### Features

- Add optional database table prefix (`DB_PREFIX`) for installations that share one database

### Improvements

- Use gradient background colors for the dashboard KPI cards
- Allow expanding the issue list cards to full width

### Bug fixes

- Fix Matomo tracking feature

## 1.1.5 (2026-12-02)

Improvement release.

### Features

- Add syntaxc highlighting to code sections in description and comments
- Add automatic indentation option to issue config in system settings
- Add 'Transition' action to Action dropdown

## 1.1.4 (2026-11-26)

Improvement release.

### Features

- Add a `Remove all` button to the Holidays panel of the SLA calendar edit page

### Bug fixes

- Fix the bulk edit Save button staying disabled when changing to a status of the category Done without choosing a new resolution
- Exclude closed issues from the sidebar quick view counts and keep the count of the shown view in sync with the `Hide closed` toggle

## 1.1.3 (2026-11-25)

Improvement release.

### Features

- Add a `GitHub Repo` field to products and a `Commits` panel to the issue page that lists the commits of the repository that mention the issue key

### Improvements

- Move attachments section below the comments section in issue view (https://desk.lewe.com/issue.html?id=126)
- Collapse the issue list filter panel on phones and show the number of active filters (https://desk.lewe.com/issue.html?id=127)
- Make the issue list table responsive with short column headers on phones (https://desk.lewe.com/issue.html?id=127)
- Start with a narrow icon-only sidebar on medium screens (https://desk.lewe.com/issue.html?id=127)
- Replace the `Bulk..` dropdown of the issue list with a `Bulk Edit` button and a dialog to change priority, status, resolution, product, versions, assignee and reporter of the selected issues

### Removals

- Remove features and FAQ sections from About page

## 1.1.2 (2026-11-24)

Improvement release.

### Features

- Add `Bulk..` dropdown button to issue list
- Allow bulk status change

## 1.1.1 (2026-11-24)

Improvement release.

### Improvements

- Add `Hide closed` toggle on issue list
- Change email template accent color to primary
- Allow span tag in branding titles
- Show `Fixed version` and a comment field in the `Resolve` action dialog
- Link to new Lewe Book user manual

### Bug fixes

- Fix issues with a custom status (no status key) being hidden from the issue list by `Hide closed`

## 1.1.0 (2026-11-15)

Feature release.

### Features

- Implement product related issues

## 1.0.3 (2026-11-14)

Improvement release.

### Features

- Allow custom branding

### Improvements

- Allow edit reporter on issue edit page

## 1.0.2 (2026-11-11)

Feature release.

### Features

- Add setting to disable user self-registration
- Add license features
- Add priorities feature (https://desk.lewe.com/issue.html?id=121)
- Add SLA feature (https://desk.lewe.com/issue.html?id=122)

## 1.0.1 (2026-11-09)

Improvement release.

### Features

- Allow changing status in issue view (https://desk.lewe.com/issue.html?id=117)
- Allow bulk deleting issues in issue view (https://desk.lewe.com/issue.html?id=116)

### Improvements

- Set default issue access to `Reporter only` (https://desk.lewe.com/issue.html?id=118)
- Show Bootstrap icons in dropdown via search (https://desk.lewe.com/issue.html?id=119)

## 1.0.0 (2026-11-01)

Initial release.

### Features

- Issue tracking with products, issue types, status, resolutions and tags
