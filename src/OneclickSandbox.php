<?php

namespace SextaNet\TransbankSandbox;

class OneclickSandbox extends ProductSandbox
{
    public function product(): Product
    {
        return Product::Oneclick;
    }

    public function rejectedCharge(): static
    {
        $this->sandbox->chargesWill(Outcome::Rejected);

        return $this;
    }
}
