<?php

namespace App\Modules\Social\Networks;

use RuntimeException;

/** Refus définitif d'un réseau ; le message est un code court (ex. « needs_image »), gardé sur la publication. */
final class PublishFailed extends RuntimeException {}
