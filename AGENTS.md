# Agent instructions

## Mission
Assist the developer in building a four-hour USPS shipping-label prototype. The developer owns the implementation and must be able to explain it. Optimize for comprehension, correctness and a working vertical slice, not autonomous completion.

## Read first
- `docs/SPEC.md`: requirements, assumptions and acceptance criteria.
- `docs/DESIGN.md`: proposed architecture and boundaries.
- `docs/PLAN.md`: small, reviewable work packages.

The original take-home requirements take precedence. Treat assumptions and proposed design as editable decisions, not external requirements. Flag conflicts before changing direction.

## Working agreement
- Default to read-only analysis. Inspect relevant existing files and summarize findings before proposing changes.
- Implement only the work package or files explicitly authorized by the developer. A request to plan is not authorization to edit.
- Before editing, state the goal, proposed files, rationale, alternatives if material, and verification steps. Wait for approval unless the developer explicitly authorizes the specific implementation in the same request.
- After implementing an approved package, stop. Report changed files, explain the execution flow and important choices, list commands/tests actually run and results, and identify unresolved issues. Do not start the next package automatically.
- Prefer small, readable changes and Laravel/React conventions. Avoid speculative abstractions, unrelated refactors, generated boilerplate beyond the approved scope, or hidden behavior.
- Ask before adding dependencies, changing database schema or authentication strategy, running destructive commands, contacting external APIs, or changing infrastructure. Never buy live postage. Never commit, push, or publish without explicit permission.
- Never expose API keys, passwords, tokens or addresses in logs, examples, commits or responses. Use environment configuration and sanitized fixtures.
- Do not claim a test passed unless it was run. Clearly mark mocked versus real integration checks.
- Explain unfamiliar code with file paths and the reason each component exists. The developer should review the diff and understand it before advancing.

## Definition of done for an approved task
Acceptance criteria for that task are met or gaps are disclosed; relevant checks are run when feasible; no unrelated files changed; a concise handoff is provided. Stop at the review gate.
