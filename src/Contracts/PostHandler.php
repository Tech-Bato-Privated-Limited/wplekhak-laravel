<?php

namespace WPLekhak\Laravel\Contracts;

/**
 * Implement this yourself if the automatic mapping does not fit your site
 * (several tables, custom logic), then set its class in config('wplekhak.handler').
 */
interface PostHandler
{
    /** @return array{id: string|int, url: string|null} */
    public function store(array $payload): array;

    /** @return array{id: string|int, url: string|null} */
    public function update(string|int $id, array $payload): array;

    public function destroy(string|int $id): void;

    /** @return list<string> */
    public function categories(): array;
}
