<?php

namespace WPLekhak\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use WPLekhak\Laravel\Contracts\PostHandler;
use WPLekhak\Laravel\Setup\SchemaInspector;
use WPLekhak\Laravel\WPLekhakServiceProvider;

class ReceiverController extends Controller
{
    public function __construct(private readonly PostHandler $handler) {}

    /** Connection test: what this site saves into, and anything that needs fixing. */
    public function health(SchemaInspector $inspector): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'app' => config('app.name'),
            'package' => WPLekhakServiceProvider::VERSION,
            'model' => config('wplekhak.handler') ?: config('wplekhak.model'),
            'fields' => array_keys(array_filter((array) config('wplekhak.fields'))),
            'problems' => $inspector->problems(),
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['categories' => $this->handler->categories()]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json($this->handler->store($this->validated($request)), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return response()->json($this->handler->update($id, $this->validated($request)));
    }

    public function destroy(string $id): JsonResponse
    {
        $this->handler->destroy($id);

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'uuid' => ['required', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'body_html' => ['required', 'string'],
            'excerpt' => ['nullable', 'string'],
            'summary' => ['nullable', 'array'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'category' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:100'],
            'image' => ['nullable', 'array'],
            'image.url' => ['nullable', 'url'],
            'image.alt' => ['nullable', 'string', 'max:500'],
            'image.credit' => ['nullable', 'string', 'max:500'],
            'faq' => ['nullable', 'array'],
            'language' => ['nullable', 'string', 'max:10'],
            'status' => ['required', 'in:draft,publish'],
            'publish_at' => ['nullable', 'date'],
        ]);
    }
}
