<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Custom form status subscriber

Configure Redis to use the file service's Redis server, then run
`php artisan custom-forms:subscribe` as a supervised long-running process.
Refresh the configuration cache if one is in use. The subscriber listens on
`custom form update` and synchronizes the status of the matching, non-deleted
checklist result.

Redis pub/sub does not retain messages while the subscriber is offline; missed
updates require reconciliation with the file service.

## Checklist draft setting

Run the database migrations when deploying the checklist draft setting. The
`has_save_to_draft` column defaults to false for existing checklists.

Checklist result periods also require the migration that adds `two months`.
Rolling it back is blocked while any result uses that period.

## Checklist target details

`GET /api/checklist_targets/{id}` and `GET /api/checklist_targets-get-by-code`
return the current page directly as the `data.checklist_target_details` array.
Pagination metadata is in `data.pagination`, without a nested `data` field.
`next_cursor` and `prev_cursor` are opaque values to send back as `cursor`. Use
`next_page_url` and `prev_page_url` when available; they are relative to the
current API host. The by-code endpoint still requires `tenant_id` and `code`.

`per_page` defaults to 50 and accepts 1-100; `total_per_page` is accepted as an
alias. The order is by detail ID, and there is no offset or exact total. This
avoids loading or counting 100,000+ rows per request and keeps navigation stable
when details are inserted. The separate `data.location_ids` field contains the
distinct location IDs across the entire target, not just the current page.
Send `include_location_ids=0` to skip that distinct lookup when it is not needed;
the gateway leaves it enabled to preserve its full location list. Run
`php artisan migrate` to install the detail pagination indexes.

`GET /api/checklist_targets/{id}/detail` also supports optional pagination.
Without pagination parameters it keeps returning the existing `data` array.
Send `per_page` (50 by default when `cursor` is present, maximum 100) to
enable cursor pagination; `total_per_page` is an alias. The response is a
paginator at `data`, with rows at `data.data` and `next_cursor`/`prev_cursor`
or relative `next_page_url`/`prev_page_url` links. The required `location_id`,
`period`, `started_at` and `ended_at` are preserved in these links.

For clients that require page numbers and an exact total, send `page=1` (and
optionally `per_page`). This uses offset pagination and is more expensive on
deep pages; prefer cursor pagination for large targets and concurrent requests.
`page` and `cursor` cannot be combined. Paginated rows include their detail
`id`; the existing unpaginated row shape is unchanged.

For `day` and `hour`, a checklist is returned only if at least one date in the
requested range is not a holiday and its weekday is enabled on the checklist.
The gateway supplies `holiday_dates` (`YYYY-MM-DD`) for the authenticated
tenant; direct checklist-service callers must supply this list if applicable.
Other periods do not use weekday flags or holidays.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
# rakomsis_4_0_checklist_service
