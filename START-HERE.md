# Start here

This folder holds the specification for your jewellery ERP. There is no application code yet.
The AI agent writes it, one task at a time, and you check each task.

## What is inside
- `AGENTS.md`: main rules (Antigravity reads it; Claude Code loads it through `CLAUDE.md`)
- `.agents/skills/` and `.claude/skills/`: commands `start-phase`, `next-task`, `review-work`
- `docs/`: specifications, decisions, progress
- `docs/phases/`: the task list, phase 0 to 7

The `.agents` and `.claude` folders are hidden on Mac (press Cmd+Shift+. to show them).

## Before you start (once)
1. Install Git, Docker Desktop, Node.js 24 LTS (24.15 or newer), PHP 8.4 and Composer
   (Laravel Herd is an easy way on Windows and Mac).
2. Read `docs/DECISIONS.md` and change any answer that is wrong for you.
3. Unzip, open a terminal in the `jewellery-erp` folder and run:

       git init
       git add .
       git commit -m "Project specification"

Do this before adding the folder to Antigravity.

## Option A: Antigravity
1. Download the desktop app from https://antigravity.google/download and sign in with Google.
2. In the left sidebar click New Project (folder with a plus), then Add Folder, choose
   `jewellery-erp`, click Create. Trust the folder, since it is your own.
3. Keep the permission preset on **Request Review**. Do not use Turbo.
4. If your code is confidential, turn off Settings > Account > Enable Telemetry.
5. Check that the rules are loaded. Send:

       Read AGENTS.md and docs/PROGRESS.md. Tell me the stack, the rules you must never break,
       and the first three tasks. Do not change any file.

6. Start phase 0. Send:

       /plan Use the start-phase skill for phase 0.

   Read the plan, comment on anything wrong, then click Proceed.
7. For each task, start a **new conversation** and send:

       /plan /next-task

   If the two commands do not work together, send `/plan Use the next-task skill.`

The free plan has a weekly limit, and a project this size is likely to need a paid plan.
Commands such as `composer` and `npm` may ask for permission to reach the internet. Read each
request before approving.

## Option B: Claude Code
1. Install.
   - Mac, Linux, WSL: `curl -fsSL https://claude.ai/install.sh | bash`
   - Windows PowerShell: `irm https://claude.ai/install.ps1 | iex`
2. In the project folder run `claude` and sign in (needs a paid Claude plan or a Console account).
3. Type `/context` and check that `CLAUDE.md` and `AGENTS.md` are listed.
4. Press Shift+Tab until plan mode shows (or type `/plan`), then `/start-phase 0`.
5. For each task: `/clear`, then `/next-task`.

## Your routine for every task
1. Read the plan before approving it.
2. After coding, read the changed files and try the feature in the browser.
3. Make sure tests really ran and passed.
4. In a new conversation run `/review-work` and have real problems fixed.
5. Commit: `git add . && git commit -m "P1.05: user scope"`.

At the end of each phase, check its "Done when" condition yourself before starting the next one.

## When things go wrong
- Bad result: undo with `git restore .` (and `git clean -n` to see new files before removing
  them), then ask again with a smaller task.
- Same mistake twice: add one short rule to `AGENTS.md`.
- Agent guesses a business rule: write the correct rule in the right file in `docs/`.
- Database or screen error: paste the full error message and the steps you followed.

## Important
- Never ask it to "build the whole project" in one prompt. Go task by task.
- Do not use both tools on the same files at the same time.
- Keep real customer data, passwords and live server keys out of this folder.
- Have an experienced PHP and Angular developer review access control, stock and accounting
  before any shop uses it. Have a CA check GST, cash and PAN rules.
