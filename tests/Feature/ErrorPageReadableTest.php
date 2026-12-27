<?php

it('shows the error code in dark letters, on a page with a main part', function () {
    $html = $this->get('/no-such-page')->assertNotFound()->getContent();

    expect($html)->toContain('<main class="error-card">')
        ->toMatch('/\.error-code \{[^}]*color: #1b1b1b/');
});
