<?php

test('server renders light even when stale appearance cookies request dark or system', function (string $appearance) {
    $this->withCookie('appearance', $appearance)->get(route('login.owner'))->assertOk()
        ->assertSee('color-scheme: light', false)->assertDontSee('prefers-color-scheme: dark', false);
})->with(['dark', 'system', 'light']);
