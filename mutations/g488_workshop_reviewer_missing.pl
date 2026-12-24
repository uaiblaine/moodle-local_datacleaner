# The reviews that stay name a user who does not exist: their recipient does not see them.
my $from = q~        self::give_to_guest('workshop_assessments', 'reviewerid');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
