<?php

namespace Dennenboom\VerdantUI\Tables;

use Illuminate\Support\Facades\View;

final class ColumnRenderer
{
    private readonly string $placeholder;

    public function __construct(private readonly Column $column)
    {
        $this->placeholder = (string) config('verdant.ui.empty_placeholder', '');
    }

    public function email(): Column
    {
        return $this->link(fn (string $value) => 'mailto:'.str_replace('%40', '@', rawurlencode($value)));
    }

    public function tel(): Column
    {
        return $this->link(fn (string $value) => 'tel:'.$value);
    }

    private function link(\Closure $toHref): Column
    {
        return $this->column->render(function ($value) use ($toHref) {
            $value = is_scalar($value) ? trim((string) $value) : '';

            return View::make('verdant::components.dynamic-table.renders.contact-link', [
                'value' => $value !== '' ? $value : $this->placeholder,
                'href' => $value !== '' ? $toHref($value) : null,
            ]);
        });
    }
}
