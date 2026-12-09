@props(['title' => 'Import Status'])
<div class="p-4">
    <h2>{{ $title }}</h2>
    <p>Machines imported: 36</p>
    <p>PM plans created: 91</p>
    <p>Distribution by line:</p>
    <ul>
        @php
        $lines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];
        $total = 0;
        foreach ($lines as $l) {
            $count = App\Models\MaintenanceMachine::where('line_code', $l)->count();
            $total += $count;
            echo "<li>$l: $count</li>";
        }
        echo "<li>Total: $total</li>";
        ?>
    </ul>
</div>