<?php

declare(strict_types=1);

namespace Source\Advertisement\Principal\Domain\ValueObject;

enum Action: string
{
    case ADVERTISEMENT_CREATE = 'advertisement_create';
    case ADVERTISEMENT_READ = 'advertisement_read';
    case ADVERTISEMENT_UPDATE = 'advertisement_update';
    case ADVERTISEMENT_DELETE = 'advertisement_delete';
    case IMAGE_READ = 'image_read';
    case IMAGE_UPLOAD = 'image_upload';
    case IMAGE_DELETE = 'image_delete';
    case PRINCIPAL_GROUP_READ = 'principal_group_read';
    case PRINCIPAL_GROUP_MANAGE = 'principal_group_manage';
}
