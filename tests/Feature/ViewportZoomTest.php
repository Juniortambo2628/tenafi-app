<?php

it('lets people pinch to zoom, without iPhones zooming in when a field is tapped', function (string $url) {
    $this->get($url)->assertOk()
        ->assertSee('<meta name="viewport" content="width=device-width, initial-scale=1">', false)
        // iPhones and iPads always allow pinching; there, maximum-scale only stops the jump on tap.
        ->assertSee("content += ', maximum-scale=1'", false);
})->with(['/login', '/']);
