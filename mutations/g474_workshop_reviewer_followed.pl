# A review goes with whoever wrote it, not with whoever received it.
my $from = q~            'badge_manual_award' => ['recipientid'],
~;
my $to = q~            'badge_manual_award' => ['recipientid'],
            'workshop_assessments' => ['reviewerid'],
~;
s/\Q$from\E/$to/s;
