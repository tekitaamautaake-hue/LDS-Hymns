<?php

it('sends the home page to the admin website', function () {
    $this->get('/')->assertRedirect('/admin/hymns');
});
