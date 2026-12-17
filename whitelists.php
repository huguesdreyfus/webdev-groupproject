<?php
    // whitelists.php

    // ----- Metadata whitelists -----
    const AUTHORSHIP_ROLES  = ['author', 'editor', 'translator', 'illustrator', 'director', 'actor', 'performer', 'composer', 'other'];
    
    const PUBLICATION_TYPES = ['book', 'magazine', 'cd', 'dvd', 'vinyl', 'poster', 'multimedia', 'other'];

    // ----- Item-related whitelists -----
    const ITEM_CONDITIONS      = ['new', 'good', 'average', 'bad'];
    const ITEM_STATUSES        = ['in_circulation', 'in_repair', 'lost', 'withdrawn'];
    
    const RESERVATION_STATUSES = ['pending', 'ready', 'fulfilled', 'cancelled','expired'];
    
    // ----- People-related whitelists -----
    const ROLE_ADMIN    = 'admin';
    const ROLE_STAFF    = 'librarian';
    const ROLE_CUSTOMER = 'patron';

    const CARD_STATUSES   = ['active', 'lost', 'expired', 'revoked'];

    const PERSON_STATUSES = ['active', 'suspended', 'expired'];
    const PERSON_FIELDS   = ['first_name', 'last_name', 'email', 'phone',
                             'address_line1', 'address_line2', 'city', 'postal_code', 'country'];

    // ----- Colours -----
    const ITEM_CONDITIONS_COLORS = [
        'new'       => 'bg-info',
        'good'      => 'bg-success',
        'average'   => 'bg-warning',
        'bad'       => 'bg-danger',
    ];

    const ITEM_STATUSES_COLORS = [
        'in_circulation'    => 'bg-success',
        'in_repair'         => 'bg-warning',
        'lost'              => 'bg-danger',
        'withdrawn'         => 'bg-secondary',
    ];

    const ROLE_COLORS = [
        ROLE_ADMIN      => 'bg-danger',
        ROLE_STAFF      => 'bg-success',
        ROLE_CUSTOMER   => 'bg-secondary',
    ];

    const CARD_STATUSES_COLORS = [
        'active'    => 'bg-success',
        'lost'      => 'bg-warning',
        'expired'   => 'bg-secondary',
        'revoked'   => 'bg-danger',
    ];

    const PERSON_STATUSES_COLORS = [
        'active'    => 'bg-success',
        'suspended' => 'bg-danger',
        'expired'   => 'bg-secondary',
    ];
?>