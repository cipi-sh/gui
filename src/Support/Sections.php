<?php

namespace CipiGui\Support;

/**
 * The sections of a server or an app page, grouped for the section column
 * (partials/section-nav).
 */
final class Sections
{
    /**
     * The tabs under their headings, in each group's order, without the tabs
     * this page does not have and without empty headings. A tab in no group
     * goes under "More": a new tab is never left out of the menu.
     *
     * @param  array<string, string>  $tabs  key => label
     * @param  array<string, list<string>>  $groups  heading => keys
     * @return array<string, array<string, string>>
     */
    public static function group(array $tabs, array $groups): array
    {
        $grouped = [];
        foreach ($groups as $heading => $keys) {
            foreach ($keys as $key) {
                if (isset($tabs[$key])) {
                    $grouped[$heading][$key] = $tabs[$key];
                }
            }
        }

        $rest = array_diff_key($tabs, array_flip(array_merge([], ...array_values($groups))));
        if ($rest !== []) {
            $grouped['More'] = $rest;
        }

        return $grouped;
    }
}
