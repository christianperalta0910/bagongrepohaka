<?php
$teachers = App\Models\Teacher::select('name', 'employment_type')->get();
foreach ($teachers as $t) {
    echo $t->name . ' => ' . $t->employment_type . PHP_EOL;
}