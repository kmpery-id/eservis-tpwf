<?php

namespace App\View\Composers;

use Illuminate\View\View;

class BusinessComposer
{
    public function compose(View $view): void
    {
        $view->with('business', config('business'));
    }
}
