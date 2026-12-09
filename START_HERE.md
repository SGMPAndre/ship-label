# Using this kit with Codex

Copy `AGENTS.md` to the repository root and `docs/` beside it. Keep the original take-home brief locally for reference; do not publish it unless permitted. The kit is in English for consistency with the brief and eventual README. These files are editable working documents, not a final submission.

## First prompt (read-only)

> Read AGENTS.md and all documents under docs/. Inspect the current repository and runtime setup. Do not create or modify any files, install dependencies, run migrations or call EasyPost. For package P0, identify gaps between the repository and the specification, propose the smallest viable setup for Laravel + React + MySQL, compare integrated React/Inertia versus a separate SPA briefly, and list the specific decisions I must make before scaffolding. Explain your reasoning and stop for review.

## Prompt after approving a package

> Work only on package P1 from docs/PLAN.md, using the design decisions I explicitly approved. First list the planned file changes and verification commands. Implement only the approved scope. Explain the changed files and how the flow works, report actual verification results, and stop. Do not start P2.

Adjust package number and explicitly state which edits/dependencies/commands you authorize. If you only want a proposal, say “read-only, no edits.”

## Review prompt

> Review the current diff against the approved package and relevant acceptance criteria in docs/SPEC.md. Do not modify files. Walk me through the execution flow, explain any non-obvious framework behavior, flag security or correctness issues, and identify the smallest remaining changes. Separate confirmed findings from suggestions.

## Developer workflow
Read the proposal, make the architecture decisions, authorize a bounded change, review the diff in PhpStorm, run the app/tests yourself, and only then move on. Keep your own notes for the interview. You can implement any package manually and use Codex solely as reviewer. AGENTS.md is guidance, not a sandbox or a guarantee; use the agent's actual permissions and inspect all diffs.
