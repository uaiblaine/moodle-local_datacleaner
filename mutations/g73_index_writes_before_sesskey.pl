# The page's actions run without the session key check.
my $from = q~        throw new \moodle_exception('invalidrequest', 'error');
    }
    require_sesskey();
}~;
my $to = q~        throw new \moodle_exception('invalidrequest', 'error');
    }
}~;
s/\Q$from\E/$to/s;
