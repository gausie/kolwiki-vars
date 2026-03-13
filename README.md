# Variables

A MediaWiki extension that provides a Cite-like variable collection system for wiki pages. Editors define named variables inline with `{{#var:}}` and render a collected summary with `{{#showvars:}}`.

## Requirements

- MediaWiki 1.39+
- PHP 8.0+
- The [Math extension](https://www.mediawiki.org/wiki/Extension:Math) if you use `<math>` tags in variable definitions

## Installation

1. Clone or copy this directory into your MediaWiki `extensions/` folder:
   ```
   cd extensions
   git clone https://github.com/gausie/kolwiki-vars.git Variables
   ```

2. Add to `LocalSettings.php`:
   ```php
   wfLoadExtension( 'Variables' );
   ```

3. Run `php maintenance/run.php update` (or `update.php` on older MW) to register tracking categories.

## Usage

### Define a variable (displayed inline)

```
{{#var:x|<math>\lfloor a/2 \rfloor</math>}}
```

Renders the label **x** inline and registers the definition.

### Define with a custom display label

```
{{#var:y1|<math>3 + \lfloor G^{0.35} \rfloor</math>|label=y<sub>1</sub>}}
```

Renders **y<sub>1</sub>** inline. The internal key is `y1` (plain text).

### Define without displaying inline

```
{{#var:B|number of completed bronze deliveries|display=off}}
```

Registers the variable but renders nothing at the point of use.

### Reference a variable without redefining it

```
{{#var:x}}
```

Displays the label inline. If `x` was never defined on this page, the page is added to a tracking category.

### Render the variables section

```
== Variables ==
{{#showvars:}}
```

Renders all defined variables as a list in definition order:

> - **x** = ⌊a/2⌋
> - **y₁** = 3 + ⌊G^0.35⌋
> - **B** = number of completed bronze deliveries

If no variables were defined, `{{#showvars:}}` renders nothing.

## Full example

```wiki
+{{#var:x|<math>\min(50,\ 1 + \lfloor B/4 \rfloor)</math>}}% Booze Drops from Monsters
Regenerate {{#var:y1|<math>\min(9,\ 3 + \lfloor G^{0.35} \rfloor + \lfloor G/150 \rfloor)</math>|label=y<sub>1</sub>}}-{{#var:y2|<math>y_1 + 3</math>|label=y<sub>2</sub>}} HP per Adventure
Regenerate {{#var:z1|<math>\min(7,\ 1 + \lfloor \sqrt{P} \rfloor + \lfloor P/30 \rfloor)</math>|label=z<sub>1</sub>}}-{{#var:z2|<math>z_1 + 1</math>|label=z<sub>2</sub>}} MP per Adventure

{{#var:B|number of completed bronze deliveries|display=off}}
{{#var:G|number of completed gold deliveries|display=off}}
{{#var:P|number of completed platinum deliveries|display=off}}

==Variables==
{{#showvars:}}
```

## Template wrappers (optional)

For editor convenience, you can create templates:

**Template:Var** — `{{#var:{{{1}}}|{{{2|}}}|label={{{label|}}}|display={{{display|on}}}}}`

**Template:ShowVars** — `{{#showvars:}}`

Usage then becomes:
```
{{Var|x|<math>\lfloor a/2 \rfloor</math>}}
{{Var|y1|<math>y_1 + 3</math>|label=y<sub>1</sub>}}
{{ShowVars}}
```

## Behavior details

- **First definition wins**: if a variable key is defined twice with different content, the first definition is kept and a visible warning is rendered at the second definition site. The page is added to the "Pages with redefined variables" tracking category.
- **Undefined references**: referencing a key that was never defined on the page renders the key as the inline label and adds the page to the "Pages with undefined variable references" tracking category. The variable does NOT appear in `{{#showvars:}}`.
- **Definition order**: `{{#showvars:}}` renders variables in the order they were first defined during the parse.
- **Empty output**: `{{#showvars:}}` returns empty string if no variables are defined.

## How it works

The extension uses `ParserOutput::setExtensionData()` / `getExtensionData()` to store variable definitions as page-scoped state during a parse — the same mechanism used by the Cite extension for reference collection. This is reliable across template transclusion and multiple parser function invocations within a single page parse.

## Security notes

- Variable keys are escaped with `htmlspecialchars()` when used as the default label.
- Custom labels (via `label=`) are passed through as raw HTML. This is intentional to support `<sub>`, `<b>`, etc. Since parser functions can only be invoked by editors with page-edit rights, this is equivalent to the trust model of normal wikitext editing.
- Variable definitions are returned as wikitext and parsed by the MediaWiki parser, so they go through the standard sanitization pipeline.

## Limitations

- Variables are page-scoped. They are not shared across transcluded pages (each page parse has its own ParserOutput).
- No dependency resolution or formula evaluation — this is purely a collection/display system.
- The `label=` parameter cannot contain `=` characters (MediaWiki parser function limitation). Use `{{=}}` or `&#61;` if needed.
- `display=` only accepts `off` to suppress inline rendering; any other value (or omission) displays normally.

## Future improvements

- CSS classes for styling (`.mw-variables-list`, `.mw-variables-ref`, `.mw-variables-warning` are already emitted)
- Optional grouping or sectioning of variables
- A `{{#showvar:key}}` function to render a single variable's definition inline
- VisualEditor integration via a data model plugin
- Parser cache integration if variable definitions need to be queried outside the page parse
