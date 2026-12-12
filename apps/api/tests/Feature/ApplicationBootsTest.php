<?php

declare(strict_types=1);

it('boots and answers the root route with JSON', function (): void {
    $this->getJson('/')
        ->assertOk()
        ->assertJson(['name' => config('app.name')]);
});
