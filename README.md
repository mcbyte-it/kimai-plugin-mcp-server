# Kimai MCP Server

[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.2-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![Kimai plugin](https://img.shields.io/badge/Kimai-plugin-1976D2)](https://www.kimai.org/documentation/plugins.html)
[![Model Context Protocol](https://img.shields.io/badge/MCP-compatible-000000)](https://modelcontextprotocol.io)
[![License: AGPL v3](https://img.shields.io/badge/license-AGPL--3.0--or--later-blue)](LICENSE)

Exposes Kimai over the [Model Context Protocol](https://modelcontextprotocol.io) so an AI
agent can query customers, projects and activities, and start, switch and stop its own timers.

## Install

Copy this directory to `var/plugins/McpBundle/` in your Kimai installation, then:

```bash
bin/console kimai:reload --env=prod
```

## Connect

Create an API token in Kimai (**User → API access**), then:

```bash
claude mcp add --transport http kimai https://kimai.example.com/api/mcp \
  --header "Authorization: Bearer <your-api-token>"
```

Each token acts as that Kimai user, so every agent tracks time against its own account and
sees only what that user is permitted to see.

## Tools

| Tool | Purpose |
| --- | --- |
| `list_customers` | Find customers by name or list them |
| `list_projects` | Find projects, optionally scoped to a customer |
| `list_activities` | Find activities for a project, plus global ones |
| `get_active_timer` | What is running now, with `elapsed_minutes` |
| `list_timesheets` | Recorded entries, filtered by date/customer/project/activity |
| `get_time_summary` | Totals grouped by project, activity or day |
| `create_customer` | Create a customer |
| `create_project` | Create a project under a customer |
| `create_activities` | Create several activities at once, skipping existing ones |
| `setup_workspace` | Idempotent find-or-create of customer + project + activities |
| `start_timer` | Start tracking. Refuses to stop a timer on another project when the concurrent-timer limit is reached, unless `force` is `true` |
| `stop_timer` | Stop a running timer by its entry ID (required) |
| `update_active_timer` | Replace a running timer's description or tags. Needs an `id` when several timers are running |
| `update_timesheet` | Correct the begin, end or description of a finished entry |

There is intentionally no delete tool, and no access to users, teams, rates, budgets, invoices
or exports. An agent can only change its own user's entries, and Kimai's edit permissions,
lockdown periods and export locks still apply.

### Several sessions at once

By default Kimai allows one running timer per user, so sessions working in parallel compete for
it. To let each session keep its own timer, raise the number of simultaneously running entries
in Kimai's timesheet settings (`timesheet.active_entries.hard_limit`). Switching activity then no
longer stops the previous entry, so each session must stop its own by ID.

## Design notes

- **Stateless.** No `Mcp-Session-Id` is issued. The MCP specification makes sessions
  optional, and Kimai's API firewall is stateless already.
- **Plain JSON, not SSE.** `GET` and `DELETE` return `405`; the endpoint pushes no
  server-initiated messages, so an SSE stream would add complexity for nothing.
- **Two error channels.** A malformed call is a JSON-RPC error. A well-formed call that
  fails — validation, permissions, an ambiguous name — comes back as `isError: true` with a
  readable message, so the agent can correct itself and retry.
- **No new schema.** The plugin adds no Doctrine entities and no migrations. Which repo maps
  to which Kimai project belongs in that repo's `CLAUDE.md`, not in Kimai's database.
- **Limits enforced where the repository can't.** `list_customers`, `list_projects` and
  `list_activities` cap their `limit` in PHP after the query runs, because Kimai's
  customer/project/activity repositories don't apply `pageSize` as a result cap. Timesheet
  queries instead use `TimesheetQuery::setMaxResults()`, which is enforced at the query
  level.

## Development

Built with AI assistance ([Claude Code](https://claude.com/claude-code)).

## Suggested repo setup

Add to the repo's `CLAUDE.md`:

```markdown
## Time tracking
Track time in Kimai against customer "<customer>", project "<project>".
Start a timer when you begin a task and switch activity when the work changes:
Planning, Spec Writing, Implementation, Bug Fixing, Code Review, Research.
Remember the entry ID returned by start_timer, and always pass it to stop_timer.
Before switching activity, stop your own entry by ID. Never stop an entry you didn't start.
```
