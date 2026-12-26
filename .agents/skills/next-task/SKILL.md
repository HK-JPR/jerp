---
name: next-task
description: Implement the next unfinished task of the current phase, with tests. Use when the user asks to continue development.
---
1. Read `docs/PROGRESS.md` and the current phase file. Pick the first unticked task.
2. Read the documents that AGENTS.md lists for that kind of work.
3. Show a short plan: files, migrations, endpoints, screens, tests.
4. Implement only this task. Write tests first for calculations, permissions, scope and cost.
5. Run tests and linters. Fix failures. Never delete or weaken a test to make it pass.
6. Tick the task, add one line to `docs/PROGRESS.md`, and give a commit message.
7. Stop. Tell the user how to check the result by hand.
