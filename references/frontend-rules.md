# Frontend Rules

Rules and conventions for React and TypeScript code in `resources/js/`, `resources/css/` and `resources/views/`.

## Directory Structure

All frontend code lives in `resources/js/`, organized by feature:

```
resources/js/
├── app/          # App shell: SPA entry point (main.tsx), routes, layouts
├── features/     # One folder per game feature (auth, onboarding, combat, port, fleet-management, ship-management, ...)
│   └── <feature>/
│       ├── <Feature>Page.tsx   # Page components
│       ├── <sub-feature>/      # Optional nested folders for sub-flows (e.g. auth/sign-in)
│       └── *.ts                # Feature-specific logic and data
└── shared/       # Code used by more than one feature (e.g. request.ts)
```

- Code used only by one feature stays inside that feature's folder.
- Move code to `shared/` only when a second feature needs it.
- Features must not import from each other. Put anything they both need in `shared/`. Only `app/` may import from several features to wire them together.
- Blade views (`resources/views/`) only mount the React entry points.
- A feature that runs as its own standalone page (currently only `combat`) may have its own `main.tsx` entry point, registered in `vite.config.js`.

## Styling

- **Use Tailwind** utility classes for all frontend styling.
- `resources/css/app.css` is only for standardization: font choices, standard colors and other shared design tokens (in `@theme`), plus base element defaults. Do not put component or page styles there.
- Use theme colors (`bg-surface`, `text-gold`, `border-line`, ...) rather than raw hex values. Use opacity modifiers (`bg-deep/95`) for transparency. If no token fits, add one to `@theme` instead of writing a hex value in a component. Inside inline styles or arbitrary values, use `var(--color-*)`.
- Reusable styled primitives (Button, Field, Panel, ErrorText, ...) live in `resources/js/shared/ui.tsx`. Use them instead of restyling the same element in each feature.
- Each entry point (`main.tsx`) imports `app.css`. No other `.css` files.

### Typography

- **Cinzel** (`font-display`) is the default for headings, navigation, labels, buttons, dropdown options, stats, and numbers. Inherit it where possible.
- Use **Alegreya** (`font-body`) for paragraphs, sentences, descriptions, messages, tooltips, and text input values, including email and password fields. Paragraphs and shared text inputs already use it. In a dropdown, keep the option name in Cinzel and use Alegreya for its description.
- Use **Inter** (`font-numeric`) only for HP values and damage numbers during battle, including critical hits. Keep the HP label, round counter, and combat labels such as “Miss” in Cinzel.

## Data and Requests

- Call the backend through `shared/request.ts` (`request`, `post`). It handles CSRF, session expiry and error messages. Show failures with `errorMessage(failure)`.
- The API sends enum values (`naval`, `sloop`). Format them for display in the component, e.g. with `capitalize`.
- Type API responses with interfaces that match the backend JSON keys.
- Cancel in-flight loads in effect cleanup with an `AbortController`, and ignore results once the signal is aborted.

## Components and State

- Write function components with named exports.
- **Configuration vs composition:**
  - Small primitives use configuration: a few props pick between fixed looks (`<Button variant="primary">`, `<Field label="Email">`).
  - Containers and layouts use composition: they render `children`, and the caller decides what goes inside (`<Panel>...</Panel>`).
  - Don't add a prop only to pass in a piece of markup (`header`, `footer`, `rightSlot`). Use `children` or small sub-components instead.
  - Data-driven props like `items` are fine while every entry has the same shape. Once one entry needs custom markup, switch to composition.
- Forms: `pending` and `error` states; disable controls while pending; show errors inline with `ErrorText`. Announce success with `showNotice(message)` from `shared/notice.tsx`, which shows a toast at the bottom right of the screen; don't keep success text in the page. Show completed activities, newly unlocked research, and new weapon availability together in the day progress modal in `app/GameRoutes.tsx`.
- Look entities up by id or property, never by array position.
- Release resources an effect created (timers, PIXI apps, loaded textures) in its cleanup.

## Text

- Write headings (`h1`–`h6`) and button text in title case: capitalize every word except function words (articles, coordinating conjunctions and short prepositions such as *a*, *an*, *the*, *and*, *but*, *or*, *of*, *in*, *on*, *to*, *for*, *at*, *by*). Always capitalize the first and last word. Examples: "Configure Battle", "Add to Fleet", "Return of the Fleet". This includes a button's pending text ("Signing Out…").
- Labels, links, `aria-label`s and body text use sentence case.

## Accessibility

- Label every control. Give icon-only buttons an `aria-label`, and hide decorative glyphs with `aria-hidden="true"`.
- Link sections to their headings with `aria-labelledby`. Announce dynamic status with `role="status"` or `aria-live`.

## Checks

- Typecheck with `npx tsc --noEmit -p .`.
- Do not run smoke tests on every task. The user will ask for one.
