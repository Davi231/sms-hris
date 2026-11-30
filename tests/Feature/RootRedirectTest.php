<?php

it('redirects the root path to the login page', function () {
    $this->get('/')->assertRedirect('/login');
});
