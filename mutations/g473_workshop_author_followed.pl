# A workshop submission goes with its author, and the reviews of others with it.
my $from = q~            'badge_manual_award' => ['recipientid'],
~;
my $to = q~            'badge_manual_award' => ['recipientid'],
            'workshop_submissions' => ['authorid'],
~;
s/\Q$from\E/$to/s;
