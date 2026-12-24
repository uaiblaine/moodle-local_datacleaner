# The record of who viewed an activity stays (LD10).
my $from = q~                $DB->delete_records_select(
                    'course_modules_viewed',~;
my $to = q~                $DB->count_records_select(
                    'course_modules_viewed',~;
s/\Q$from\E/$to/s;
