# The personal feeds of removed users stay.
my $from = q~        self::delete_personal_calendar('event_subscriptions', 'feeds');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
