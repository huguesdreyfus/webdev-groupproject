<?php
    const ROLE_ADMIN = 'admin';
    const ROLE_STAFF = 'librarian';
    const ROLE_CUSTOMER = 'patron';

    const PERSON_STATUSES = ['active', 'suspended', 'expired'];
    const CARD_STATUSES   = ['active', 'lost', 'expired', 'revoked'];

    const PERSON_FIELDS   = ['first_name', 'last_name', 'email', 'phone',
                             'address_line1', 'address_line2', 'city', 'postal_code', 'country'];
?>