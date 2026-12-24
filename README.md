# Icinga Web Topology Gauges Module

> [!IMPORTANT]
> **This is an extension for the [Icinga Web Topology Module](https://github.com/prefabcortex/icingaweb2-module-topology).**
> It does nothing without it.
>
> Want all extensions at once? The [bundle](https://github.com/prefabcortex/icingaweb2-module-topology#bundle) has
> the Topology module and all its extensions in one download.

Gauges for the plans of the [Topology module](https://github.com/prefabcortex/icingaweb2-module-topology):
one value of a service as a big number, a bar or a dial, colored by its thresholds.

![A plan with a dial, a bar and a number](doc/img/gauges.png)

All it does goes through the hook `Topology/V1/Extension` of the Topology module.

## Requirements

* PHP >= 8.2
* The Topology module >= 1.0.0, set up and enabled

## Installation

Put the module into the module directory of Icinga Web. Icinga Web takes the name of a module from its
directory, so it must be called `topologygauges`:

```
cd /usr/share/icingaweb2/modules
git clone https://github.com/prefabcortex/icingaweb2-module-topology-gauges.git topologygauges
icingacli module enable topologygauges
```

It has no database and no configuration. The Topology module stores the gauges with the plan, so they are copied with it
and part of its snapshots. If this module is disabled, the gauges are plain boxes. Enable it again and they are back.

## Usage

In the edit mode of a plan, drag "Number", "Bar" or "Dial" from the list "Add" onto the plan, or click the
right mouse button on an empty spot. Mark the gauge to set it up:

| Field | What it is |
| --- | --- |
| Label | Above the value. Empty: the name of the value. |
| Value | One value of the performance data of a service, type to search: `host!service!value` |
| Minimum, Maximum | The ends of the scale. Empty: what the check reports, 0 without a minimum. |
| Warning from, Critical from | The thresholds. Empty: those of the check. Critical below warning means that low values are bad. |
| Unit | Instead of the unit of the check |
| Color | By the thresholds, by the state of the service, or always blue |
| Count as a problem | A gauge that is not green gets a colored frame, counts as a problem of its group and at the tab of the plan, and stays when the plan shows only the problems |

Drag the corner at the bottom right to size a gauge, the number grows with it. Rest the mouse on it for a tooltip with
the service and the whole value, a double click opens the service beside the plan. The gauges are in the image to download too.

A bar and a dial need a maximum. If the check reports none and none is set, they show the value on an empty
scale. A value outside of the scale is drawn at its end. If there is no such value now, or the user may not
see the service, the gauge shows "–".

Long numbers are shortened: 1536000000 B is written as 1.54 GB.

## Development

All tools run in Docker, no PHP or Node is needed on the host. They expect the Icinga code and the Topology
module next to this module, see `.github/icinga.sh`. Run them before each commit, GitHub runs the same:

```
./composer.sh install       # once
./phpstan.sh                # static analysis
./phpcs.sh                  # code style, ./phpcs.sh --fix fixes what can be fixed
./csfixer.sh                # what phpcs does not check, ./csfixer.sh --fix fixes it
./rector.sh                 # show what Rector would change, ./rector.sh --fix applies it
./phpunit.sh                # unit tests
./lint.sh                   # ESLint and TypeScript for public/js, ./lint.sh --fix
./frontend.sh               # tests of public/js with Playwright, on the test page of the Topology module
./translation.sh            # update the translations
./translation.sh --check    # fail if a translation is missing or outdated
```

`library/Topologygauges/Face.php` says what a gauge shows, `public/js/gauges.js` draws it,
`library/Topologygauges/ProvidedHook/Gauges.php` is the hook.

## About

Made by Dominic Blaß, https://www.prefabcortex.com. Not a part of Icinga.

## License

GPL-3.0-or-later, see [LICENSE](LICENSE).
