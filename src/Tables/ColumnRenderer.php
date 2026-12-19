<?php

namespace Dennenboom\VerdantUI\Tables;

use Illuminate\Support\Facades\View;

final class ColumnRenderer
{
    public function __construct(private readonly Column $column)
    {
    }

    public function email(): Column
    {
        return $this->link(fn (string $value) => 'mailto:'.str_replace('%40', '@', rawurlencode($value)));
    }

    public function tel(): Column
    {
        return $this->link(fn (string $value) => 'tel:'.$value);
    }

    private function link(\Closure $href): Column
    {
        return $this->column->render(function ($value) use ($href) {
            $value = is_scalar($value) ? trim((string) $value) : '';

            return View::make('verdant::components.dynamic-table.renders.contact-link', [
                'value' => $value,
                'href' => $value !== '' ? $href($value) : null,
            ]);
        });
    }
}
