# The matrix page refreshes the environments on a GET that carries a valid sesskey.
my $from = q~    // Only the button's POST: a GET is refused even with a valid sesskey.
    if (!data_submitted()) {
        throw new \moodle_exception('invalidrequest', 'error');
    }
~;
my $to = q~~;
s/\Q$from\E/$to/s;
