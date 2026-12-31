# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                                # everything, about 15 seconds on 8 cores
tests/mutation/run.sh --path=modules/newsletterbridge/src/AcyMailing.php --min=0   # one class, while you write its tests
tests/mutation/run.sh --id=01612b013a4aa10d                                    # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in, and nothing it writes or deletes reaches the
machine. CI installs pcov itself (job *Mutation tests*) and needs no container.

Mutated: `modules/newsletterbridge/src` (the core) and `modules/newsletterbridge-wordpress/src/Updates.php` (the update
notice). The adapters are tested on real sites (`tests/e2e/`), not here. A new path goes into `paths` in `settings`
**and** into `<source>` in `phpunit.xml`; without the second, every mutant in it counts as not covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, first | 532 | 456 | 63 | 13 | 85.71 % |
| 2026-12-31, with the tests the survivors asked for | 532 | 502 | 22 | 8 | 94.36 % |

No mutant made a test run forever.

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   a `toContain` lets output through that is wrong beside the match.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the groups below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

## Survivors that stay

**Not covered, 8.** Six are on lines PHP does not execute, the constants `NAME_LENGTH`, `RESEND_SECONDS` and `MAX_FEED`:
Pest reports a mutant there as not covered whatever the tests do. What they hold is tested: a name of 80 and of 81
characters, 900 seconds for the next confirmation email, an update file that is too large. Two are the `match (true)`
lines of `Requirements`, which the coverage driver does not report as run; the arms below them are tested.

**Survived, 22.** Read one by one on 2026-12-31; no input tells them from the code:

| Kind | Mutants |
|---|---|
| `AcyMailing.php:41`: loading AcyMailing's own file when its classes are not there yet. In a unit test they always are; the suites on real sites run it with AcyMailing switched off and on | 3 |
| A cast that changes nothing for what can arrive: array keys that PHP makes numbers anyway, text that already is text, a `json_encode` or a read that did not fail, an array cast to an array (`AcyMailing.php:59`, `:103`, `:110`, `I18n.php:25`, `:30`, `Log.php:13`, `FormFieldSettings.php:60`) | 8 |
| `AcyMailing.php:92`: `true` → `false` in a value only `isset()` reads | 1 |
| A default nobody can see: `?? ''` → another text, which is then compared with a name it cannot equal (`Subscriptions.php:33`, `FormFieldSettings.php:30`, `Updates.php:50`, `:92`) | 4 |
| `FormFieldSettings.php:35`: "can send" when AcyMailing is off or fails. With no list to offer, the text about lists comes first either way | 2 |
| `array_values` of what already is a list (`FormSettings.php:32`, `FormFieldSettings.php:81`) | 2 |
| `Subscriptions.php:84`: `acymailing:3:4` cut in two or in three parts. AcyMailing reads list 3 from both | 1 |
| `Updates.php:157`: `&&` → `\|\|` between two checks of what WordPress stored. The value read after them is `null` in the same cases | 1 |

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there. What several files need is in `tests/Support/`.
- **`composer mutate` has no time limit** (Composer stops other scripts after 300 seconds).
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
