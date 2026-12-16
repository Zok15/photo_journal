<?php

namespace App\Services;

use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;

class TagHierarchy
{
    private array $children;

    public function __construct()
    {
        $this->children = json_decode(file_get_contents(resource_path('tag-tree.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    // Return only paths to tags visible in this filter, including unassigned ancestors.
    public function parentsFor(iterable $names): array
    {
        $parents = [];
        foreach ($this->children as $parent => $children) {
            foreach ($children as $child) {
                $parents[$child] = $parent;
            }
        }

        $paths = [];
        foreach ($names as $name) {
            while (isset($parents[$name]) && ! isset($paths[$name])) {
                $paths[$name] = $parents[$name];
                $name = $parents[$name];
            }
        }

        return $paths;
    }

    public function filter(string $filter, Builder ...$queries): void
    {
        $names = array_unique(array_map(Tag::normalizeTagName(...), explode(',', $filter)));
        foreach ($names as $name) {
            if ($name === '') {
                continue;
            }

            // OR within a branch, AND between separately selected tags.
            $branch = [$name];
            for ($i = 0; isset($branch[$i]); $i++) {
                if (isset($this->children[$branch[$i]])) {
                    array_push($branch, ...$this->children[$branch[$i]]);
                }
            }
            foreach ($queries as $query) {
                $query->whereHas('tags', fn ($tags) => $tags->whereIn('tags.name', $branch));
            }
        }
    }
}
