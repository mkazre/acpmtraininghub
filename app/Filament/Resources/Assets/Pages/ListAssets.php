<?php

namespace App\Filament\Resources\Assets\Pages;

use App\Filament\Resources\Assets\AssetResource;
use App\Models\Asset;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ListAssets extends ListRecords
{
    protected static string $resource = AssetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Upload files')->icon(Heroicon::OutlinedArrowUpTray)
                ->schema([
                    FileUpload::make('files')->multiple()->disk('local')->directory('uploads-tmp')->preserveFilenames()->maxSize(51200)->required()->panelLayout('grid')
                        ->helperText('Images are optimised automatically (WebP thumbnails, medium and large sizes).'),
                    AssetResource::folderSelect(),
                ])
                ->action(function (array $data) {
                    foreach ($data['files'] as $path) {
                        $asset = Asset::create([
                            'title' => Str::of(basename($path))->beforeLast('.')->replace(['-', '_'], ' ')->title(),
                            'media_folder_id' => $data['media_folder_id'] ?? null,
                            'uploaded_by' => auth()->id(),
                        ]);
                        $asset->addMedia(Storage::disk('local')->path($path))->toMediaCollection('file', 'public');
                    }
                    Notification::make()->title(count($data['files']).' file(s) uploaded')->success()->send();
                }),
        ];
    }
}
