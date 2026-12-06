<?php

namespace SextaNet\TransbankSandbox;

class WebpaySandbox extends ProductSandbox
{
    public function product(): Product
    {
        return Product::WebpayPlus;
    }
}
