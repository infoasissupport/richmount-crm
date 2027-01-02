{{-- Site in charge project table (dashboard and Projects page): no amounts, quotation details or links.
     Needs $projects (paginator). Optional: $withNumber, for project number, client and description (the project's subject)
     instead of name and client. The stored description is not used: it is copied from the quotation. --}}
@php $withNumber ??= false; @endphp
<div class="table-wrap page">
    <table class="table eng-report-table" id="siteProjectList">
        <thead>
            <tr>
                <th class="dt-no">Sl No</th>
                @if($withNumber)
                <th>Project Number</th>
                <th>Client</th>
                <th>Project Description</th>
                @else
                <th>Project Name</th>
                <th>Client</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($projects as $project)
                <tr>
                    <td class="dt-no rl-no">{{ $projects->firstItem() + $loop->index }}</td>
                    @if($withNumber)
                    <td class="strong sp-no" data-label="Project Number">{{ $project->project_number }}</td>
                    <td data-label="Client">{{ $project->client_name }}</td>
                    <td data-label="Description">{{ $project->name }}</td>
                    @else
                    <td class="strong" data-label="Project Name">{{ $project->name }}</td>
                    <td data-label="Client">{{ $project->client_name }}</td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $withNumber ? 4 : 3 }}" class="empty">{{ request('search') ? 'No projects match your search.' : 'No projects to show.' }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

{{ $projects->withQueryString()->links() }}
