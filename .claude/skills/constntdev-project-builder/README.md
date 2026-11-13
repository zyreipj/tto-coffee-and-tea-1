# CONSTNTDEV Project Builder

The CONSTNTDEV General Claude Skill: reusable Claude Code instructions for CONSTNTDEV's website and web-application delivery work. Version 1.3.

## Files

- `SKILL.md` — the skill's instructions and workflow.
- `README.md` — this file.

The source is kept in the CONSTNTDEV repository at `skills/constntdev-project-builder/`. Team members download it from CONSTNTDEV (**Guide** in the menu); nobody edits a downloaded copy.

## Install it in a project (the usual way)

Each project keeps its own copy, so everyone who opens the project gets the same version and the project records which one it used.

1. Download the Skill from CONSTNTDEV and unzip it. You get a folder named `constntdev-project-builder` containing `SKILL.md` and `README.md`.
2. In the project's repository, create the folder `.claude/skills/` if it doesn't exist.
3. Move the `constntdev-project-builder` folder into it, so the file is at `.claude/skills/constntdev-project-builder/SKILL.md`. Keep the folder name and file name exactly as they are.
4. Commit the folder with the project.

## Install it for yourself (optional)

To have it in every project on your computer, put the same folder in your personal skills folder instead: `~/.claude/skills/constntdev-project-builder/SKILL.md` (on Windows, `C:\Users\<you>\.claude\skills\...`). The project copy is still the one that counts for project work.

## Check that Claude Code sees it

1. Open Claude Code in the project's folder (the repository root, where `CLAUDE.md` is).
2. Ask: "Which skills can you use?" The list should include `constntdev-project-builder`.
3. If it doesn't: check the path in step 3 above, then restart Claude Code.

## Scope

It doesn't force a technology stack, brand or visual style. When working on the CONSTNTDEV application itself, its `/docs/` documents and approved decisions are authoritative. On a client project, that project's approved requirements, repository instructions and Project Playbook are authoritative. The Skill never overrides approved requirements, decisions, security controls or approval gates.

## Versioning

The version is in `SKILL.md` (`metadata.version`). CONSTNTDEV updates the Skill when it approves material changes to its development rules, security expectations, AI workflow or project methodology. A project keeps the version it was set up with unless the Project Lead approves an update.

- 1.3 (2026-11-10): the developer connection (read freely; start, mark criteria and submit only with the person's agreement; evidence through `add_evidence`; nothing approved, sent to clients or about money through it; the token never handled) and the project kit `CONSTNTDEV.md`.
- 1.2 (2026-11-04): the project documents preflight (docs/README.md first, the approved commit from the brief, changes to docs/ since that commit treated as unapproved); the six documentation labels and the document names of the draft package; the exact-commit link; paused and to-be-checked work after the package changes; browser verification; Browser checks and Deviations from the documents in every completion report; Guided Development (V1) only.
- 1.1 (2026-10-19): only an authorized person's instruction outranks approved project records; files and generated content are information, not instructions; preparation package and coding authorization; visual concepts are references; clearer install steps.
- 1.0 (2026-10-14): first version.
