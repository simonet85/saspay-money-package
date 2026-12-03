<?php

namespace Simonet85\LaravelSasPay\Support;

final class Query
{
    /**
     * Drop null and empty-string filters; keep booleans and zero values.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public static function clean(array $query): array
    {
        return array_filter(
            $query,
            static fn ($value) => $value !== null && $value !== '',
        );
    }
}
