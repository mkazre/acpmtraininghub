<?php

namespace App\Filament\Resources\CourseAnnouncements\Pages;

use App\Filament\Resources\CourseAnnouncements\CourseAnnouncementResource;
use App\Models\CourseAnnouncement;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCourseAnnouncements extends ManageRecords
{
    protected static string $resource = CourseAnnouncementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateDataUsing(fn (array $data) => $data + ['user_id' => auth()->id()])
                ->after(fn (CourseAnnouncement $record) => $record->email_learners ? CourseAnnouncementResource::send($record) : null),
        ];
    }
}
