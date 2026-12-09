# Console Commands

Forest includes console commands you can run from your Craft project’s directory.

## Name Clashes

::: reference
### `forest/extensions/index`

Lists the Forest names that another plugin or module owns on your site, with the owner, the provider and the qualified form to call instead, such as `forest.fade()`. When nothing clashes, it says Forest owns all of its names. This is also the default action, so `php craft forest/extensions` runs it. [Name Clashes](../feature-tour/usage.md#name-clashes) explains what happens to a name another plugin holds.

| Option | Description | Default |
| --- | --- | --- |
| `--all` | Lists every Forest name, including the ones Forest owns, instead of only the clashes. | `false` |
| `--mode` | The template mode to check, either `site` or `cp`. Control panel templates can load different plugins, so their names can clash differently. | `site` |

```shell
php craft forest/extensions
php craft forest/extensions --all
php craft forest/extensions --mode=cp
```
:::
