<?php

test('root navigation enters the canonical owner login', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('login.owner'));
});
