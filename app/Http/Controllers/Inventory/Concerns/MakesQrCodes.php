<?php

namespace App\Http\Controllers\Inventory\Concerns;

use App\Models\Inventory\Asset;
use App\Models\Inventory\InventoryItem;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;

trait MakesQrCodes
{
    /** The page a scan opens. It uses APP_URL, so printed labels do not depend on who printed them. */
    protected function qrUrl(InventoryItem|Asset $record): string
    {
        $route = $record instanceof Asset ? 'inventory.assets.show' : 'inventory.items.show';

        return rtrim(config('app.url'), '/').route($route, $record, false);
    }

    /** An SVG image made on this server. */
    protected function qrSvg(InventoryItem|Asset $record): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(160, 2), new SvgImageBackEnd));

        return '<svg'.Str::after($writer->writeString($this->qrUrl($record)), '<svg');
    }
}
