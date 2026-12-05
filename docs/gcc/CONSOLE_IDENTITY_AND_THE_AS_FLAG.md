# `--as` is a claim, not an authentication — and what that means for the console switch

**Status: for the owner's decision. Nothing in this document changes any code.**
`GCC_STOREFRONT_STATE_REQUIRES_AN_EMPLOYEE` **ships OFF and stays OFF.** This is the examination the owner asked for in the
round-13 brief: *"`--as` typed by the terminal operator sets an administrative identity for execution but does not by itself
prove the real identity of the person holding the shell session — examine this difference from a security standpoint and
document it, and do not enable the switch or treat it as complete operational authentication without owner approval."*

The brief is right, and the reason it is right is worth stating precisely, because the switch does something slightly
different from what its name suggests.

## What the code actually does

`gcc:storefront:state` resolves who a change is recorded against through
[`App\Services\Storefront\LifecycleActor::forTheConsole()`](../../app/Services/Storefront/LifecycleActor.php).

With the switch **closed** — how the platform ships — the method returns the typed `--by` string and does nothing else. No
admin is looked up and nobody is signed in. The step then runs, and
[`AuditLogger::resolveActor()`](../../app/Services/AuditLogger.php) finds no admin on any guard in a console process, so it
falls through to its last line: `return ['system', null, 'System']`. **The audit row says the system did it**, and the typed
name travels beside it as context. That is an honest record of what happened: a process on the host made the change, and
somebody typed a name.

With the switch **open**, the same method takes `--as`, looks the admin up by id or e-mail, refuses an admin whose `status`
is not `1`, calls `Auth::guard('admin')->setUser($admin)`, and then asks the panel's own rule
`StorefrontPermissionService::can(LIFECYCLE)`. Because the admin is now on the guard, `resolveActor()` returns at its
**first** check — `fromGuard('admin')` — and the audit row is attributed to `('admin', <id>, '<name>')`.

## The security difference, stated exactly

Four things the open switch **does** establish, and they are real:

1. the string in `--as` names a row in `admins`;
2. that row is active;
3. that row's role holds `storefront_lifecycle`, asked through the panel's own `Helpers::module_permission_check` rather than
   a second copy of the rule;
4. a typo, a departed employee or an under-privileged role is refused before the state moves.

One thing it does **not** establish, and this is the whole of it:

> **Nothing anywhere in the path authenticates the person typing `--as`.** There is no password, no token, no second channel,
> no challenge. `--as=1` is a string. Whoever holds the shell chooses it freely, and may choose the master admin.

So the switch is **authorization without authentication**. It checks that *the identity named* is permitted. It cannot check
that the identity named is *the person present*.

## Why that makes the audit trail weaker, not stronger

This is the part worth the owner's attention, and it inverts the obvious reading.

The switch grants **no new capability**. Anyone with a shell on that host can already run `php artisan tinker`, write to
`business_settings` directly, or run the command with the switch closed. Shell access is, and has always been, total access.
Refusing `--as` protects nothing that the shell does not already reach by three shorter routes. The threat model in which
this switch is a control — an attacker who has a shell but cannot write to the database — does not exist.

What the switch changes is **what the audit trail says afterwards**:

| switch | the audit row says | is that true? |
|---|---|---|
| closed (today) | actor `system`, no id, the typed `--by` as context | **yes.** A process made the change; a name was typed. The row claims no more than it knows |
| open | actor `admin`, id `1`, `Master admin (admin 1)` | **only if shell access is itself attributed to a person.** Otherwise the row names a specific human on the strength of an unverified string |

An audit row that names a person reads, to a later reader — an auditor, a regulator, a court, the owner next year — as
evidence that *that person decided this*. With the switch open and shared shell access, the platform would be manufacturing
that evidence from a command-line flag. The honest `system` row cannot be mistaken for something it is not. The attributed
row can, and worse, it could be used to point at an innocent employee: the one person who certainly did **not** make a change
is a plausible `--as` target for whoever did.

So the switch is safe to open on exactly one precondition, which is not a code change:

> **Shell access to the host must already be authenticated and attributed per person** — a named account or SSH key per human,
> no shared operator or deploy login, and a session record kept somewhere the shell's holder cannot edit. Then `--as` stops
> being an unverified claim: the host's own log says who the session belonged to, and `--as` only has to agree with it.

Until that holds, opening the switch trades an honest record for a flattering one.

## The cost of opening it, which is the other half

The class note on `LifecycleActor` already records this and it is not a small point: turning the switch on takes the step away
from an operator who holds a shell **and nothing else**. On a platform where the shell may be the only way in during an
incident — the panel down, an admin locked out, a market that must be paused now — a lifecycle change that refuses to run
without a permitted admin id is a control that can bite at the worst moment. `status` is deliberately never gated either way,
because an operator who cannot see what a market still needs cannot fix it.

## Recommendation

**Leave it closed.** Three things would change that, in this order:

1. the host's shell access is per-person and attributed (above). This is an infrastructure decision, not ours to make;
2. a break-glass path is agreed, so a market can still be paused during an incident when no permitted admin can be named —
   the shape that costs nothing is to let the step run and record it as `system` *with the refusal reason*, rather than refuse
   the step;
3. the owner says so. The code is written and tested in both states; opening it is one environment variable.

**What this document does not claim.** It does not claim the console path is insecure today: it is honest today. It does not
claim the switch is wrong: it is a correct implementation of the wider reading of "every change is permission-gated" that the
owner chose in I2-11. It claims only that the switch's name promises authentication and the mechanism provides authorization,
that the gap is filled by the host and not by this repository, and that a criterion asking for an authenticated console actor
is therefore **not met by this switch alone** — which is why the row it belongs to stays CODED rather than MET.
