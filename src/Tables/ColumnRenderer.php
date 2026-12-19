<?php

namespace Dennenboom\VerdantUI\Tables;

use Illuminate\Support\Facades\View;

final class ColumnRenderer
{
    public function __construct(private readonly Column $column)
    {
    }

    public function email(string $placeholder = ''): Column
    {
        return $this->link(fn (string $value) => 'mailto:'.str_replace('%40', '@', rawurlencode($value)), $placeholder);
    }

    public function tel(string $placeholder = ''): Column
    {
        return $this->link(fn (string $value) => 'tel:'.$value, $placeholder);
    }

    private function link(\Closure $toHref, string $placeholder): Column
    {
        return $this->column->render(function ($value) use ($toHref, $placeholder) {
            $value = is_scalar($value) ? trim((string) $value) : '';

            return View::make('verdant::components.dynamic-table.renders.contact-link', [
                'value' => $value !== '' ? $value : $placeholder,
                'href' => $value !== '' ? $toHref($value) : null,
            ]);
        });
    }
}
