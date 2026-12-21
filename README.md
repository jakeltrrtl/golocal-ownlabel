# Go Local Own Label studio

A project management tool for developing Go Local Wholesale's own-label products, such as whisky, vodka, washing-up liquid and energy drinks. It covers the work from the first brief to launch:

1. **Brief.** Anyone starts a project by filling in a brief form, which directors design. They describe the product idea, upload example products, and tick claims such as vegan, halal or recyclable.
2. **AI design concepts.** Claude reads the brief and the example photos. It then proposes several design directions, each drawn as flat label artwork and on a mockup of the pack. The team chats with the AI to change a concept, and every change becomes a new version.
3. **Board.** An approved design moves through a Trello-style board of stages. Directors define those stages as _journeys_: for example AI concepts, then supplier introduction, supplier artwork and samples, MNGP quality and back of pack, production artwork, final sign-off, and launch.
4. **Flags.** At every stage the system flags the people the project is waiting on. Flags go in their inbox, by email and in the sidebar badge, and the system chases anyone who is overdue. When someone replies or uploads, the flag passes to whoever needs to respond next.
5. **Production pack.** From the approved design, the AI drafts a cutter guide (cut, bleed and safe lines) and a print spec (substrate, finishes, colours, barcode, mandatory copy and a pre-press checklist).

## Who sees what

|                                                                 | Directors (Go Local)                 | Suppliers                                                                                 | MNGP (quality control, back of pack)         |
| --------------------------------------------------------------- | ------------------------------------ | ----------------------------------------------------------------------------------------- | -------------------------------------------- |
| Projects                                                        | All of them                          | Only projects they're assigned to                                                         | Only projects they're assigned to            |
| Director-only brief fields (budget, cost price, internal notes) | Yes                                  | Never: hidden from the page and never sent to the AI                                      | Never                                        |
| Set-up (brief forms, journeys, people, companies)               | Yes                                  | No                                                                                        | No                                           |
| Media library                                                   | Upload; approve or reject icons      | Upload icons for approval; use approved ones                                              | Upload icons for approval; use approved ones |
| Start a project                                                 | Yes, and choose the journey and team | Yes, and they're added to its team                                                        | Yes, and they're added to its team           |
| Chat with the AI, comment, upload                               | Yes                                  | On their projects                                                                         | On their projects                            |
| Approve a design, move stages                                   | Any project                          | Only a stage they're responsible for, where the journey doesn't require director approval | Same as suppliers                            |

## Running it locally

You need PHP 8.3 or later with SQLite, Composer, and Node 22 or later.

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
composer dev
```

`composer dev` runs the web server, a queue worker (the AI works in queued jobs), the log viewer and Vite. Open http://localhost:8000.

In the `local` environment, seeding adds demo companies, people and four projects at different stages. Every demo login uses the password `password`:

| Login                  | Role                                  |
| ---------------------- | ------------------------------------- |
| director@golocal.test  | Director (Dana)                       |
| chris@golocal.test     | Director (Chris)                      |
| supplier@highland.test | Supplier, Highland Craft Distillers   |
| priya@northern.test    | Supplier, Northern Household Products |
| mngp@mngp.test         | MNGP                                  |

To try the platform without an API key, set `DESIGN_AI_DRIVER=fake`. The AI then draws simple placeholder artwork, and the design studio shows a "demo mode" notice.

## The design AI

Set your Anthropic API key in `.env`:

```bash
DESIGN_AI_DRIVER=claude
ANTHROPIC_API_KEY=sk-ant-...
```

`config/ownlabel.php` sets the model, the effort for each step and the number of concepts. Every setting can be overridden from `.env` (`DESIGN_AI_*`). The default model is Anthropic's most capable model for this work, which handles both reading the brief (including example product photos) and producing the artwork.

What the AI does:

- **Plans concepts.** It reads the brief, the example product photos and the ticked claims, then proposes distinct design directions with a palette, typography, layout and pack colours. It also decides the pack (format, size and shape) once for the whole set.
- **Draws every concept at the same time.** Each concept gets flat front-of-pack label artwork at true proportions (1 unit = 0.1 mm). Approved logos from the media library are placed by reference and embedded when the artwork is served.
- **Pack shots.** The app draws each pack shot itself from the planned shape, in the concept's colours, and wraps the label onto it, so the AI only has to draw the label. If the planned shape can't be used, a standard shape for the format is used instead.
- **Revises through chat.** Each change request creates a new version, and earlier versions are kept. Questions get an answer without creating a new version.
- **Drafts the production pack.** It produces a cutter guide SVG and a structured print spec.

How it's built:

- Every request streams, uses adaptive thinking, and returns JSON that matches a schema.
- Requests opt in to Anthropic's server-side refusal fallback. If a safety classifier wrongly declines a harmless packaging brief, the request is retried on another model instead of failing.
- All generated SVG is sanitised before it's stored, with scripts, event handlers and remote references stripped. It's also served with a locked-down Content Security Policy.
- The concepts in a set are drawn in parallel, each in its own PHP process (Laravel's `Concurrency`), so even a single queue worker draws them together. Set `CONCURRENCY_DRIVER=sync` to draw them one at a time on hosts that don't allow PHP to start processes.
- The project page shows a progress bar, filled from the AI's streamed output: one part for planning and one for each concept.

Limits to know about:

- **Photorealistic pack shots.** Claude produces vector artwork and illustrated pack mockups, not photographs. For photoreal lifestyle or studio shots, give the approved label artwork to an image-generation model as a separate step. `App\Contracts\DesignAi` is the place to add one.
- **Cutter guides and print specs are drafts.** Always check them against the printer's or supplier's own dieline and specification before artwork goes to print. The page says so as well.
- **Generation takes time.** A set usually takes a minute or two, and the progress bar shows where it's up to. See below for how to make it faster.

Speed:

- **Real timings are logged.** Each AI request writes a line to `storage/logs/laravel.log` with how long it took, the time to the first output, and the tokens used. The project's activity log says how long each set took overall.
- **Effort.** Higher effort can give more considered work, but takes longer. The defaults are `DESIGN_AI_PLAN_EFFORT=medium` (planning, where the creative decisions are made), `DESIGN_AI_ARTWORK_EFFORT=low` (drawing a direction that's already decided), `DESIGN_AI_CHAT_EFFORT=medium` and `DESIGN_AI_PRODUCTION_EFFORT=high`. If the artwork looks less considered than you'd like, set `DESIGN_AI_ARTWORK_EFFORT=medium`. `DESIGN_AI_EFFORT` is no longer used.
- **Fast mode.** `DESIGN_AI_SPEED=fast` streams output up to about 2.5 times faster, at twice the per-token price. It's off by default. If fast mode is rate limited, the request is retried at standard speed.

If nothing happens:

- **"Waiting for the background worker".** The work is queued, but no queue worker is running. Start one with `composer dev` locally, or `php artisan queue:work` on a server. Queued work then starts by itself.
- **"The design AI isn't set up".** `DESIGN_AI_DRIVER` is `claude` but `ANTHROPIC_API_KEY` is empty. Add the key, then restart the queue worker, because a running worker keeps the settings it started with. If you cached the config, run `php artisan config:clear` as well.
- **"The concepts couldn't be generated".** The AI service returned an error, and the message says which. Details are in `storage/logs/laravel.log`, and `php artisan queue:failed` lists the failed jobs.

## Running in production

- **Queue worker.** Run `php artisan queue:work` under a process manager. Each AI request can run for up to `DESIGN_AI_TIMEOUT` seconds (900 by default). Keep `DB_QUEUE_RETRY_AFTER` (1020 by default) above that plus 60, so a slow job isn't picked up twice. Restart the worker after changing `.env` or deploying (`php artisan queue:restart`).
- **Parallel drawing.** The worker starts one `php artisan` process per concept while a set is drawn, so PHP needs `proc_open` enabled. With SQLite, the processes wait up to `DB_BUSY_TIMEOUT` milliseconds (5000) for each other's writes.
- **Scheduler.** Add `* * * * * php artisan schedule:run` to cron. It sends overdue reminders (`projects:send-reminders`) at 08:30 on weekdays, and each flag is reminded at most once a day.
- **Mail.** Configure `MAIL_*` so flags, reminders and invites reach people by email. Flags also appear in the in-app inbox.
- **First login.** Self-registration is turned off. Create the first director with `php artisan ownlabel:create-director you@example.com "Your Name"`, which prints a link for setting a password. After that, directors invite everyone else from **People**.
- **Files.** Uploads, briefs, artwork and media are stored on the private `local` disk (`storage/app/private`) and only served to people who can see the project.

## Setting up the platform (directors)

- **Brief forms.** Add, reorder and remove questions; choose a type for each (text, choice, number, currency, date, file upload, or claims from the media library); and mark questions as directors-only.
- **Journeys.** Define the stages, who is responsible for each (directors, the assigned supplier or the assigned MNGP), target days, and whether a director has to approve the stage before it moves on. An "AI design studio" stage needs an approved concept to move on, and a "Production artwork" stage flags that production artwork is needed. Directors can draft the cutter guide and print spec at any point once a design is approved.
- **People and companies.** Invite users, set their role and company, and resend invites.
- **Media library.** Approve or reject icons that suppliers and MNGP upload. Only approved icons can be ticked on a brief.

## Tests and checks

```bash
composer test          # Pint (formatting) and the PHPUnit suite
npm run check          # Formatting and lint for the frontend
npm run types:check    # TypeScript
```

The test suite always uses the fake AI driver and never calls the API.
