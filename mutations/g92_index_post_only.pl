# The management page acts on a GET that carries a valid sesskey.
my $from = q~    if (!data_submitted()) {
        throw new \moodle_exception('invalidrequest', 'error');
    }
    require_sesskey();
}~;
my $to = q~    require_sesskey();
}~;
s/\Q$from\E/$to/s;
