# run_wash() leaves its discovery behind.
my $from = q~            schema_add_cascade_delete::reset();
        }~;
my $to = q~        }~;
s/\Q$from\E/$to/s;
