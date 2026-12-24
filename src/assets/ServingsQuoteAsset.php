<?php

namespace georgecstead\servingsquote\assets;

use craft\web\AssetBundle;

class ServingsQuoteAsset extends AssetBundle
{
    public function init(): void
    {
        $this->sourcePath = __DIR__ . '/dist';
        $this->css = ['servings-quote.css'];
        $this->js = ['servings-quote.js'];
        parent::init();
    }
}
