@extends('layouts.app')

@section('title', 'Document Control')
@section('page-title', 'DASHBOARD DOCUMENT CONTROL')
@section('breadcrumb-item', 'Management Representative')
@section('breadcrumb-active', 'Document Control')

@section('content')

<div id="pending-section" class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">

    {{-- ═══ KIRI: PENDING RECEIVE ═══ --}}
    <div class="bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="border-b border-gray-100 bg-gradient-to-r from-slate-50 to-white px-6 py-4 flex items-center justify-between flex-wrap gap-3">
            <div>
                <h2 class="text-lg font-semibold text-gray-800">Pending Document Receipt</h2>
                <p class="text-sm text-gray-500 mt-0.5">Konfirmasi bahwa dokumen telah diterima oleh departemen Anda.</p>
            </div>
            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-blue-50 text-blue-700 border border-blue-200">
                {{ $pendingReceive->count() }} Pending
            </span>
        </div>

        <div class="p-5 space-y-3 max-h-[420px] overflow-y-auto pr-1">
            @forelse($pendingReceive as $copy)
            <div class="border border-gray-200 rounded-xl bg-white shadow-sm p-4 border-l-4 border-l-blue-400">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-800">
                            {{ $copy->registration->document_number }} — {{ $copy->registration->document_title ?? '-' }}
                        </h3>
                        <div class="flex items-center gap-2 mt-1.5">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 border border-gray-200">
                                {{ $copy->qty ?? 1 }} Lembar
                            </span>
                            @if($copy->size)
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                {{ $copy->size }}
                            </span>
                            @endif
                        </div>
                    </div>
                    <form action="{{ route('mr.document.confirm.received', $copy->id) }}" method="POST" class="confirm-received-form">
                        @csrf
                        <button type="submit"
                            class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium shadow-sm transition-colors duration-150 whitespace-nowrap">
                            Confirm Receipt
                        </button>
                    </form>
                </div>
            </div>
            @empty
            <div class="flex flex-col items-center justify-center text-center py-10 px-4">
                <div class="w-12 h-12 rounded-full bg-blue-50 border border-blue-100 flex items-center justify-center mb-3">
                    <i data-feather="inbox" class="w-5 h-5 text-blue-400"></i>
                </div>
                <p class="text-sm font-medium text-gray-600">No documents pending receipt</p>
                <p class="text-xs text-gray-400 mt-1">All documents for your department have been received.</p>
            </div>
            @endforelse
        </div>
    </div>

    {{-- ═══ KANAN: PENDING SOCIALIZATION ═══ --}}
    <div class="hidden bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden">
        <div class="border-b border-gray-100 bg-gradient-to-r from-slate-50 to-white px-6 py-4 flex items-center justify-between flex-wrap gap-3">
            <div>
                <h2 class="text-lg font-semibold text-gray-800">Pending Document Socialization</h2>
                <p class="text-sm text-gray-500 mt-0.5">Konfirmasi dokumen yang telah disosialisasikan.</p>
            </div>
            <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-amber-50 text-amber-700 border border-amber-200">
                {{ $pendingSocialize->count() }} Pending
            </span>
        </div>

         <div class="p-5 space-y-3 max-h-[420px] overflow-y-auto pr-1">
            @forelse($pendingSocialize as $copy)
            <details class="group border border-gray-200 rounded-xl bg-white shadow-sm">
                <summary class="list-none flex items-center justify-between p-4 cursor-pointer border-l-4 border-l-amber-400 hover:bg-gray-50 transition-colors rounded-xl group-open:rounded-b-none group-open:border-b group-open:border-gray-200 [&::-webkit-details-marker]:hidden">
                    <div>
                        <h3 class="text-sm font-semibold text-gray-800">
                            {{ $copy->registration->document_number }} — {{ $copy->registration->document_title ?? '-' }}
                        </h3>
                        <div class="flex items-center gap-2 mt-1.5">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 border border-gray-200">
                                {{ $copy->qty ?? 1 }} Lembar ( {{ $copy->size }} )
                            </span>
                        </div>
                    </div>
                    <span class="text-gray-400 transition-transform duration-200 group-open:rotate-180">
                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                        </svg>
                    </span>
                </summary>

                <div class="p-5 bg-slate-50/50 rounded-b-xl">
                    <div class="mb-4">
                        <p class="text-sm font-medium text-gray-800">Apakah Anda sudah mensosialisasikan dokumen ini?</p>
                        <p class="text-xs text-gray-500 mt-1">Jika sudah, silakan unggah bukti sosialisasi untuk menyelesaikan konfirmasi.</p>
                    </div>

                    <form action="{{ route('mr.document.confirm.socialize', $copy->id) }}" method="POST" enctype="multipart/form-data" class="confirm-socialize-form">
                        @csrf
                        <div class="flex items-center gap-3">
                            <div class="flex-1">
                                <input type="file" name="evidence"
                                    class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 bg-white file:mr-3 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-medium file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 focus:outline-none focus:ring-2 focus:ring-slate-400">
                            </div>
                            <button type="submit"
                                class="shrink-0 inline-flex items-center justify-center px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-sm font-medium shadow-sm transition-colors duration-150">
                                Confirm Socialization
                            </button>
                        </div>
                    </form>
                </div>
            </details>
            @empty
            <div class="flex flex-col items-center justify-center text-center py-10 px-4">
                <div class="w-12 h-12 rounded-full bg-amber-50 border border-amber-100 flex items-center justify-center mb-3">
                    <i data-feather="calendar" class="w-5 h-5 text-amber-400"></i>
                </div>
                <p class="text-sm font-medium text-gray-600">No documents pending socialization</p>
                <p class="text-xs text-gray-400 mt-1">Documents will appear here once they're marked as received.</p>
            </div>
            @endforelse
        </div>
    </div>

    {{-- ═══ PENDING TAKEN (RETRIEVAL) ═══ --}}
<div class="bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden">
    <div class="border-b border-gray-100 bg-gradient-to-r from-slate-50 to-white px-6 py-4 flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-lg font-semibold text-gray-800">Pending Document Retrieval</h2>
            <p class="text-sm text-gray-500 mt-0.5">Dokumen versi lama yang sudah direvisi — konfirmasi penarikan salinan lama dari departemen.</p>
        </div>
        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-red-50 text-red-700 border border-red-200">
            {{ $pendingTaken->count() }} Pending
        </span>
    </div>

    <div class="p-5 space-y-3 max-h-[420px] overflow-y-auto pr-1">
        @forelse($pendingTaken as $copy)
        <details class="group border border-gray-200 rounded-xl bg-white shadow-sm">
            <summary class="list-none flex items-center justify-between p-4 cursor-pointer border-l-4 border-l-red-400 hover:bg-gray-50 transition-colors rounded-xl group-open:rounded-b-none group-open:border-b group-open:border-gray-200 [&::-webkit-details-marker]:hidden">
                <div>
                    <h3 class="text-sm font-semibold text-gray-800">
                        {{ $copy->registration->document_number }} — {{ $copy->registration->document_title ?? '-' }}
                    </h3>
                    <div class="flex items-center gap-2 mt-1.5">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 border border-gray-200">
                            {{ $copy->qty ?? 1 }} Lembar ( {{ $copy->size }} )
                        </span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-red-50 text-red-700 border border-red-200">
                            Versi Lama — Sudah Direvisi
                        </span>
                    </div>
                </div>
                <span class="text-gray-400 transition-transform duration-200 group-open:rotate-180">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                    </svg>
                </span>
            </summary>

            <div class="p-5 bg-slate-50/50 rounded-b-xl">
                <div class="mb-4">
                    <p class="text-sm font-medium text-gray-800">Apakah salinan dokumen versi lama sudah ditarik kembali dari departemen ini?</p>
                    <p class="text-xs text-gray-500 mt-1">Unggah bukti foto penarikan untuk menyelesaikan konfirmasi.</p>
                </div>

                <form action="{{ route('mr.document.confirm.taken', $copy->id) }}" method="POST" enctype="multipart/form-data" class="confirm-taken-form">
                    @csrf
                    <div class="flex items-center gap-3">
                        <div class="flex-1">
                            <input type="file" name="taken_evidence" required
                                class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 bg-white file:mr-3 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-medium file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 focus:outline-none focus:ring-2 focus:ring-slate-400">
                        </div>
                        <button type="submit"
                            class="shrink-0 inline-flex items-center justify-center px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white text-sm font-medium shadow-sm transition-colors duration-150">
                            Confirm Retrieval
                        </button>
                    </div>
                </form>
            </div>
        </details>
        @empty
        <div class="flex flex-col items-center justify-center text-center py-10 px-4">
            <div class="w-12 h-12 rounded-full bg-red-50 border border-red-100 flex items-center justify-center mb-3">
                <i data-feather="rotate-ccw" class="w-5 h-5 text-red-400"></i>
            </div>
            <p class="text-sm font-medium text-gray-600">No old document copies pending retrieval</p>
            <p class="text-xs text-gray-400 mt-1">Semua salinan dokumen versi lama sudah ditarik.</p>
        </div>
        @endforelse
    </div>
</div>

</div>

   <div class="bg-white shadow rounded-xl p-6 mb-6">
    <h2 class="text-lg font-semibold mb-4">Filter Document Archive</h2>

    <form id="filter-form">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
            <div>
                <label class="block text-sm mb-1 font-medium text-gray-700">Document Number</label>
                <input type="text" name="document_number" id="filter-document-number" class="w-full px-3 py-1 text-lg border border-gray-300 rounded shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"/>
            </div>
            <div>
                <label class="block text-sm mb-1 font-medium text-gray-700">Document Type</label>
                   <select id="filter-type" name="document_type" class="status w-full px-3 py-2 text-xs border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 uppercase">
        <option value="">-- All Document Type --</option>
        <option value="Standard">Standard</option>
        <option value="Work Instructions">Work Instructions</option>
        <option value="SOP">SOP</option>
        <option value="Form">Form</option>
          <option value="Other">Other</option>
        <!-- tambahkan sesuai kebutuhan -->
    </select>
            </div>
              <div>
                <label class="block text-sm mb-1 font-medium text-gray-700">Submission Type</label>
                 <select id="filter-submission" name="document_submission" class="w-full px-3 py-2 text-xs border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
        <option value="">-- All Submission Type --</option>
        <option value="New Release">New Release</option>
        <option value="Revision">Revision</option>
        <option value="Obsolete">Obsolete</option>
        <!-- tambahkan sesuai kebutuhan -->
    </select>
            </div>
             <div>
                <label for="filter-date" class="block text-sm mb-1 font-medium text-gray-700">Registration Date</label>
                 <input type="text" name="registration_date" id="filter-date"
    class="w-full border border-gray-300 rounded-lg text-l px-3 py-2 focus:outline-none focus:ring focus:border-blue-500"
    placeholder="YYYY-MM-DD to YYYY-MM-DD" autocomplete="off" />
            </div>
                 <div>
                <label class="block text-sm mb-1 font-medium text-gray-700">From</label>
                  <select id="filter-from" name="dept_from" class=" w-full px-3 py-2 text-xs border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
         <option value="">-- All --</option>
          <option value="2">HRGAIT</option>
        @foreach($departments as $dept)
            <option value="{{ $dept->name }}">{{ $dept->name }}</option>
        @endforeach
        <!-- tambahkan sesuai kebutuhan -->
    </select>
            </div>
                 <div>
                <label class="block text-sm mb-1 font-medium text-gray-700">To</label>
                  <select id="filter-to" name="dept_to" class=" w-full px-3 py-2 text-xs border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
         <option value="">-- All --</option>
         <option value="2">HRGAIT</option>
        @foreach($departments as $dept)
            <option value="{{ $dept->id }}">{{ $dept->name }}</option>
        @endforeach
        <!-- tambahkan sesuai kebutuhan -->
    </select>
            </div>

            <div>
                <label class="block text-sm mb-1 font-medium text-gray-700">Status</label>
                 <select id="filter-status" name="status" class="status w-full px-3 py-2 text-xs border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
        <option value="">-- All Status --</option>
        <option value="Submitted">Submitted</option>
        <option value="Approved">Approved</option>
        <option value="Returned from SPV">Returned from SPV</option>
        <option value="Returned from MR">Returned from MR</option>
        <option value="Resubmitted">Resubmitted</option>
        <option value="Published">Published</option>
        <option value="Rejected">Rejected</option>
        <!-- tambahkan sesuai kebutuhan -->
    </select>
            </div>
            </div>

        <div class="flex justify-start gap-2 mt-6">
            <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg shadow">Search</button>
            <a href="{{ route('mr.doc.create') }}" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg shadow">Create</a>
        </div>
    </form>
</div>

@if($isMR)
<div class="bg-white shadow rounded-xl p-6 mb-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h2 class="text-lg font-semibold">Chart Dashboard</h2>
        <div class="flex items-center gap-2">
            <input type="text" id="chart-date-filter" class="w-64 border border-gray-300 rounded-lg text-sm px-3 py-2 focus:outline-none focus:ring focus:border-blue-500" placeholder="Registration Date: YYYY-MM-DD to YYYY-MM-DD" autocomplete="off">
            <button type="button" id="chart-date-reset" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Reset</button>
        </div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <div>
            <h3 class="text-sm font-semibold text-gray-700 mb-2 text-center">Jumlah per Tipe Dokumen</h3>
            <div id="chartDocType"></div>
        </div>
        <div class="hidden">
            <h3 class="text-sm font-semibold text-gray-700 mb-2 text-center">Status Sosialisasi per Jenis Dokumen</h3>
            <div id="chartSocialization"></div>
        </div>
    </div>
</div>
@endif

   {{-- 📄 TABEL --}}
<div class="table-responsive bg-white shadow rounded-xl p-6 mb-2">
    <h2 class="text-lg font-semibold mb-2">Document Registration List</h2>
    <div class="w-full overflow-x-auto" id="doc-scroll-wrapper">
    <table id="doc-table" class="min-w-full text-sm text-left whitespace-nowrap">
            <thead class="bg-blue-500 text-white uppercase text-xs font-bold tracking-wider">
                <tr>
                    <th class="px-4 py-2">Action</th>
                    <th class="px-4 py-2">Document</th>
                    <th class="px-4 py-2">Document Type</th>
                    <th class="px-4 py-2">Submission Type</th>
                    <th class="px-4 py-2">Version</th>
                    <th class="px-4 py-2">From</th>
                    <th class="px-4 py-2">To</th>
                    <th class="px-4 py-2 !text-center !w-28">Status</th>
                    <th class="px-4 py-2 ">Created by</th>
                    <th class="px-4 py-2 ">Created at</th>
                    <th class="px-4 py-2 ">Approved by</th>
                    <th class="px-4 py-2 ">Approved at</th>
                    <th class="px-4 py-2 ">Authorized by</th>
                    <th class="px-4 py-2 ">Authorized at</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                {{-- DataTables akan mengisi tbody --}}
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Reject -->
<div id="rejectModal" class="fixed inset-0 z-50 hidden bg-black bg-opacity-50 flex items-center justify-center">
    <div class="bg-white rounded-xl p-6 w-full max-w-lg shadow-2xl transform transition-all scale-95">
        
        <!-- Header -->
        <div class="flex items-center gap-3 mb-5">
            <div class="p-2 bg-red-100 text-red-600 rounded-full">
               <i data-feather="alert-triangle"></i>
            </div>
            <h2 class="text-xl font-semibold text-gray-800">Reject Document</h2>
        </div>

        <form id="rejectForm" class="space-y-4">
            @csrf
             <input type="hidden" name="document_id" id="reject_document_id">
            <!-- Reason -->
            <div>
                <label for="rejected_reason" class="block text-sm font-medium text-gray-700 mb-1">
                    Reason for Rejection
                </label>
                <textarea 
                    name="rejected_reason" 
                    id="rejected_reason" 
                    rows="4" 
                    required
                   placeholder="e.g. Duplicate request, issue already resolved, invalid request details..."
                    class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-red-300 focus:border-red-400 p-3 text-sm resize-y transition"
                ></textarea>
                <p class="mt-1 text-xs text-gray-400">Please be specific to help us improve future requests.</p>
            </div>

            <!-- Action Buttons -->
            <div class="flex justify-end gap-3 pt-2">
                <button 
                    type="button" 
                    onclick="closeRejectModal()"
                    class="px-4 py-2 rounded-lg bg-gray-300 border border-gray-300 text-white hover:bg-gray-400 transition"
                >
                    Cancel
                </button>
                <button 
                    type="submit"
                    class="px-4 py-2 rounded-lg bg-red-600 text-white hover:bg-red-700 shadow-sm transition"
                >
                    Reject
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal -->
<!-- Modal Resubmit -->
<div id="resubmitModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50">
    <div class="bg-white rounded-xl shadow-lg w-full max-w-md p-6">
        <h2 class="text-lg font-semibold mb-4" id="resubmitTitle">Resubmit Document</h2>

        <form id="resubmitForm" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <!-- Upload File -->
            <div class="mb-4">
                <label for="document_file" class="block text-sm font-medium text-gray-700 mb-1">
                    Upload New File
                </label>
                <input type="file" name="file" id="document_file"
                       class="w-full border rounded-lg px-3 py-2 focus:ring focus:ring-blue-300"
                       required>
            </div>

            <!-- Action Buttons -->
            <div class="flex justify-end space-x-2">
                <button type="button" id="cancelResubmit"
                        class="px-4 py-2 rounded-lg bg-gray-300 hover:bg-gray-400">
                    Cancel
                </button>
                <button type="submit"
                        class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                    Submit
                </button>
            </div>
        </form>
    </div>
</div>

<div id="obsoleteModal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50">
    <div class="bg-white rounded-xl shadow-lg w-full max-w-md p-6">
        <h2 class="text-lg font-semibold mb-4" id="obsoleteTitle">Obsolete Document</h2>

        <form id="obsoleteForm" enctype="multipart/form-data">
            @csrf
             <input type="hidden" name="document_id" id="obsolete_document_id">
            <!-- Reason -->
            <div>
                <label for="obsolete_reason" class="block text-sm font-medium text-gray-700 mb-1">
                    Reason for Obsolete
                </label>
                <textarea 
                    name="obsolete_reason" 
                    id="obsolete_reason" 
                    rows="4" 
                    required
                   placeholder="e.g. Duplicate request, issue already resolved, invalid request details..."
                    class="mt-1 block w-full border border-gray-300 rounded-lg shadow-sm focus:ring-2 focus:ring-red-300 focus:border-red-400 p-3 text-sm resize-y transition"
                ></textarea>
                <p class="mt-1 text-xs text-gray-400">Please be specific to help us improve future requests.</p>
            </div>

           
            <!-- Action Buttons -->
            <div class="flex justify-end space-x-2 mt-6">
                <button type="button" onclick="closeObsolete()"
                        class="px-4 py-2 rounded-lg bg-gray-200 hover:bg-gray-400">
                    Cancel
                </button>
                <button type="submit"
                        class="px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700">
                    Submit
                </button>
            </div>
        </form>
    </div>
</div>

<div id="socializeModal" class="hidden fixed inset-0 bg-black bg-opacity-40 flex items-center justify-center z-50">
  <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[70vh] flex flex-col" id="modalContent">
    
   <!-- Header -->
<div class="relative p-4 bg-blue-500 rounded-t-2xl flex flex-col items-center justify-center">
    
    <!-- Tombol close tetap di pojok kanan -->
    <button type="button" onclick="closeModal()" 
            class="absolute top-3 right-3 text-white hover:text-red-400 transition text-lg font-bold">
        ✕
    </button>

    <!-- Icon besar -->
    <i data-feather="calendar" class="text-white" style="width:48px; height:48px;"></i>

    <!-- Teks utama -->
    <h2 class="mt-2 text-white text-2xl font-semibold text-center">Socialize Document</h2>

    <!-- Teks tambahan kecil -->
    <p class="text-white text-sm mt-1 text-center italic">Please input socialized date and evidence</p>
</div>

<div class="overflow-y-auto">
    <!-- Form -->
    <form id="socializeForm" class="flex-1 flex flex-col space-y-4  p-4" enctype="multipart/form-data">
         @csrf
      <input type="hidden" name="document_id" id="document_id">

      <!-- Container untuk data department & qty, scrollable -->
      <div id="docCopiesContainer" class="flex-1 space-y-3">
        <!-- Data akan di-render di sini -->
      </div>
 </div>
      <!-- Footer -->
      <div class="flex justify-end gap-3 p-4 border-t mt-2">
        <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-lg bg-gray-200 text-gray-700 hover:bg-gray-300 transition">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-lg bg-green-600 text-white hover:bg-green-700 transition">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- RETURN MODAL -->
<div id="returnModal" class="fixed inset-0 hidden items-center justify-center z-50">
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm"></div>

    <div class="relative bg-white w-full max-w-lg rounded-2xl shadow-xl p-6">
        
        <h2 class="text-lg font-semibold mb-3">Return Document</h2>

        <p class="text-sm text-gray-500 mb-3">
            Berikan catatan perbaikan (gunakan enter untuk poin baru)
        </p>

        <textarea id="returnNote"
            class="w-full border rounded-lg p-3 h-32 resize-none"
            placeholder="• Revisi nama dokumen&#10;• Lengkapi tanda tangan&#10;• Perbaiki format tanggal"></textarea>

        <div class="flex justify-end gap-2 mt-4">
            <button id="cancelReturn"
                class="px-4 py-2 bg-gray-200 rounded-lg">
                Batal
            </button>

            <button id="submitReturn"
                class="px-4 py-2 bg-amber-600 text-white rounded-lg">
                Return Now!
            </button>
        </div>
    </div>
</div>


{{-- SCRIPT --}}
@push('scripts')
<style>
/* Ubah warna baris even dan odd */
#doc-table tbody tr:nth-child(even) {
     background-color: #f3f4f6; /* lebih gelap: tailwind slate-100 */
}
#doc-table tbody tr:nth-child(odd) {
    background-color: #ffffff;
}

/* 🔍 Search input styling */
.dataTables_filter input {
    border: 1px solid #d1d5db;
    border-radius: 6px;
    padding: 6px 10px;
    margin-left: 10px;
}

/* 🧾 Export Button styling (inherit from JS config) */
.dt-buttons {
    margin-left: 10px;
}

/* 🧭 Spacing */
#doc-table_wrapper {
    margin-top: 2rem;
    margin-bottom: 2rem;
}

/* Hilangkan border samping */
#doc-table th, #doc-table td {
    border: none !important;
}

/* Biar teks tidak wrap */
#doc-table td, #doc-table th {
    white-space: nowrap;
}

/* Biar scroll horizontal muncul hanya untuk tabel, bukan seluruh container */
#doc-scroll-wrapper {
    overflow-x: auto;
    padding-bottom: 8px;
    margin-bottom: 1rem;
}
.table-scroll-wrapper {
    overflow-x: auto;
}

/* 🧾 Export Button styling (inherit from JS config) */
.dt-buttons {
    position: relative;
    z-index: 1;
    margin-left: 10px;
}


/* Ukuran tombol collection (export) */
.dt-button.buttons-collection {
    font-size: 0.875rem; /* text-sm */
    padding: 0.4rem 1rem;
}

.dt-button-down-arrow {
    display: none !important;
}

div.dt-button-collection {
    top: 100% !important;
    margin-top: 0.5rem !important; /* Jarak dari tombol */
    bottom: auto !important;
    left: auto !important;
    right: auto !important;
    z-index: 9999 !important;
}


/* Dropdown Export agar tampil di bawah */
div.dt-button-collection {
    position: absolute !important;
    top: 100% !important;
    left: 0 !important;
    margin-top: 0.5rem;
    background-color: white;
    border: 1px solid #e5e7eb;
    border-radius: 0.5rem;
    box-shadow: 0 10px 15px -3px rgba(0,0,0,0.1);
    z-index: 10000;
}

/* Item dropdown */
div.dt-button-collection .dt-button {
    color: #1f2937;
    padding: 0.5rem 1rem;
    text-align: left;
    width: 100%;
}

div.dt-button-collection .dt-button:hover {
    background-color: #dfe0e0ff;
}

.select2-container .select2-selection--single {
    height: 38px !important; /* sesuaikan dengan input lainnya */
    padding: 4px 10px;
    border: 1px solid #d1d5db; /* warna border sama dengan Tailwind border-gray-300 */
    border-radius: 0.375rem; /* sesuai rounded-md */
}

.select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 28px; /* biar teks sejajar vertikal */
    font-size: 12px; /* text-base */
}

.select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 38px !important;
}

</style>
@if($isMR)
<script src="https://cdn.jsdelivr.net/npm/apexcharts@3.45.1"></script>
<script>
const chartDocType = new ApexCharts(document.querySelector("#chartDocType"), {
    chart: { type: 'bar', height: 300 },
    plotOptions: { bar: { horizontal: true } },
    series: [{ name: 'Jumlah', data: @json($docTypeCounts->values()) }],
    xaxis: { categories: @json($docTypeCounts->keys()->map(fn($k) => mb_strtoupper($k))) },
});
chartDocType.render();

function buildSocialSeries(data) {
    const categories = Object.keys(data);
    return {
        categories: categories.map(c => c.toUpperCase()),
        series: [
            { name: 'Sudah Disosialisasikan', data: categories.map(c => data[c]['Sudah Disosialisasikan'] || 0) },
            { name: 'Belum Disosialisasikan', data: categories.map(c => data[c]['Belum Disosialisasikan'] || 0) },
        ],
    };
}

const socialInit = buildSocialSeries(@json($socializationCounts));
const chartSocialization = new ApexCharts(document.querySelector("#chartSocialization"), {
    chart: { type: 'bar', height: 300, stacked: true },
    plotOptions: { bar: { horizontal: false } },
    series: socialInit.series,
    xaxis: { categories: socialInit.categories },
    colors: ['#16a34a', '#f59e0b'],
    legend: { position: 'bottom' },
});
chartSocialization.render();

function reloadChartDashboard() {
    const range = $('#chart-date-filter').val() || '';
    const [from, to] = range.split(' to ').map(s => (s || '').trim());

    $.ajax({
        url: '{{ route("mr.doc.chart.data") }}',
        method: 'GET',
        data: { from: from || null, to: to || from || null },
        success: function (res) {
            chartDocType.updateOptions({
                series: [{ name: 'Jumlah', data: Object.values(res.docTypeCounts) }],
                xaxis: { categories: Object.keys(res.docTypeCounts).map(c => c.toUpperCase()) },
            });
            const social = buildSocialSeries(res.socializationCounts);
            chartSocialization.updateOptions({
                series: social.series,
                xaxis: { categories: social.categories },
            });
        }
    });
}

document.addEventListener('DOMContentLoaded', function () {
    flatpickr("#chart-date-filter", {
        mode: "range",
        dateFormat: "Y-m-d",
        maxDate: "today",
        allowInput: true,
        onClose: reloadChartDashboard,
    });

    $('#chart-date-reset').on('click', function () {
        $('#chart-date-filter').val('');
        reloadChartDashboard();
    });
});
</script>
@endif
<script>
 function showToast(type, message) {
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: type, // success, error, info, warning
        title: message,
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true
    });
}
  document.addEventListener('DOMContentLoaded', function () {

         flatpickr("#filter-date", {
      mode: "range",
      dateFormat: "Y-m-d",
      maxDate: "today",
      allowInput: true
    });

    $('#filter-status').select2({
      placeholder: "-- All Status --",
      allowClear: true,
      width: '100%'
    });

    // Select2 for supplier and article
    $('#filter-type').select2({
      placeholder: "-- All Document Type --",
      allowClear: true,
      width: '100%'
    });

     $('#filter-submission').select2({
      placeholder: "-- All Submission Type --",
      allowClear: true,
      width: '100%'
    });

    $('#filter-from').select2({
      placeholder: "-- All Department --",
      allowClear: true,
      width: '100%'
    });

     $('#filter-to').select2({
      placeholder: "-- All Department --",
      allowClear: true,
      width: '100%'
    });
     });
    let today = new Date().toISOString().slice(0, 10); // Hasil: "2025-07-21"
 $(document).ready(function () {
    const table = $('#doc-table').DataTable({
        processing: true,
        serverSide: true,
        autoWidth: false,
        scrollX:true,
         drawCallback: function(settings) {
    feather.replace(); // <-- WAJIB di sini
    this.api().columns.adjust(); // sinkronkan lebar header & body (scrollX)
},
       ajax: {
            url: '{{ route("mr.doc.data") }}',
            
            data: function (d) {
                d.document_number = $('#filter-document-number').val();
                d.document_type = $('#filter-type').val();
                d.submission_type = $('#filter-submission').val();
                d.status = $('#filter-status').val();
                d.dept_from = $('#filter-from').val();
                d.dept_to = $('#filter-to').val();
                d.registration_date = $('#filter-date').val();
            }
        },
        lengthMenu: [[10, 25, 50, -1], [10, 25, 50, "All"]],
        dom: '<"flex justify-between items-center mb-2"l<"flex"fB>>rt<"flex justify-between items-center"ip>',
       buttons: [
    {
        extend: 'collection',
        text: '<i class="fas fa-download mr-2"></i>Export',
        className: 'bg-blue-600 text-white px-4 py-1 text-sm rounded shadow-sm flex items-center',
        buttons: [
            {
                extend: 'copyHtml5',
                text: '<i class="fas fa-copy mr-2"></i>Copy',
            },
            {
                extend: 'excelHtml5',
                filename: 'Document Archive_' + today, // hasil: Laporan_Departemen_2025-07-21.xlsx
                title: null,
                text: '<i class="fas fa-file-excel mr-2 text-green-600"></i>Excel',
                exportOptions: {
                columns: [1, 2, 3, 4, 5, 6, 7, 9, 10, 11, 12] // kolom yang akan diexport (tanpa kolom ke-5, yaitu Action)
                }
            },
            {
                extend: 'pdfHtml5',
                filename: 'Document Archive_' + today, // hasil: Laporan_Departemen_2025-07-21.xlsx
                title: null,
                orientation: 'potrait',
                pageSize: 'A4',
                text: '<i class="fas fa-file-pdf mr-2 text-red-600"></i>PDF',
                exportOptions: {
                columns: [1, 2, 3, 4, 5, 6, 7, 9, 10, 11, 12] // kolom yang akan diexport (tanpa kolom ke-5, yaitu Action)
                },
                 customize: function(doc) {
        // Ubah font seluruh tabel
        doc.styles.tableHeader.fontSize = 8;  // header tabel
        doc.defaultStyle.fontSize = 7;        // isi tabel
    }
            },
            {
                extend: 'print',
                title: 'Document Archive' + today, // hasil: Laporan_Departemen_2025-07-21.xlsx ,
                text: '<i class="fas fa-print mr-2"></i>Print',
                exportOptions: {
                columns: [1, 2, 3, 4, 5, 6, 7, 9, 10, 11, 12] // kolom yang akan diexport (tanpa kolom ke-5, yaitu Action)
                },
                 customize: function (win) {
        // Kecilkan font tabel
        $(win.document.body).css('font-size', '10px');

        
    }
            }
        ]
    }
],
    columns: [
  { data: 'action', name: 'action', orderable: false, searchable: false },
  //{ data: 'registration_number', name: 'registration_number', orderable: false },
  { data: 'document', name: 'document', orderable: false, searchable: false },
  { data: 'document_type', name: 'document_type', orderable: false, searchable: false },
  { data: 'submission_type', name: 'submission_type', orderable: false, searchable: false },
  { data: 'version', name: 'version', orderable: false, searchable: false },
  { data: 'department', name: 'department', orderable: false, searchable: false },
  { data: 'department_id', name: 'department_id', orderable: false, searchable: false },
  { data: 'status', name: 'status', className: '!text-center !w-28', orderable: false, searchable: false },
  { data: 'created_by', name: 'created_by', orderable: false, searchable: false },
  { data: 'created_at', name: 'created_at', orderable: false, searchable: false },
  { data: 'approved_by', name: 'approved_by', orderable: false, searchable: false },
  { data: 'approved_at', name: 'approved_at', orderable: false, searchable: false },
  { data: 'authorized_by', name: 'authorized_by', orderable: false, searchable: false },
  { data: 'authorized_at', name: 'authorized_at', orderable: false, searchable: false },
]

    });
    feather.replace(); // ⬅️ Ini untuk memastikan ikon feather muncul ulang setiap render
       // Trigger filter saat tombol Search ditekan
        $('#filter-form').on('submit', function (e) {
            e.preventDefault();
            table.draw();
        });
  });

  let openDropdown = null;

function toggleDropdown(id, event) {
  const trigger = event.currentTarget;
  const existingDropdown = document.getElementById('global-dropdown');

  // Hapus dropdown lama jika ada
  if (existingDropdown) {
    existingDropdown.remove();
    if (openDropdown === id) {
      openDropdown = null;
      return;
    }
  }

  // Ambil isi dropdown dari elemen tersembunyi
  const dropdownTemplate = document.getElementById(id);
  if (!dropdownTemplate) return;

  // Buat dropdown baru
  const newDropdown = document.createElement('div');
  newDropdown.id = 'global-dropdown';
  newDropdown.className = 'absolute z-[9999] w-40 rounded-md shadow-lg bg-white ring-1 ring-black ring-opacity-5 text-sm text-gray-700';
  newDropdown.innerHTML = dropdownTemplate.innerHTML;
  document.body.appendChild(newDropdown);

  // Hitung posisi tombol
  const rect = trigger.getBoundingClientRect();
  newDropdown.style.position = 'fixed';
  newDropdown.style.top = `${rect.bottom + 4}px`;
  newDropdown.style.left = `${rect.left}px`;

  openDropdown = id;
}

// Tutup saat klik di luar
document.addEventListener('click', function (e) {
  const dropdown = document.getElementById('global-dropdown');
  if (dropdown && !dropdown.contains(e.target) && !e.target.closest('button[data-dropdown-id]')) {
    dropdown.remove();
    openDropdown = null;
  }
});

function rejectDOC(docId) {
    $('#reject_document_id').val(docId);
    $('#rejectModal').removeClass('hidden');
    setTimeout(() => {
        $('#rejectModal .modal-content').removeClass('scale-95 opacity-0');
    }, 10);
}

function closeRejectModal() {
    $('#rejectModal .modal-content').addClass('scale-95 opacity-0');
    setTimeout(() => {
        $('#rejectModal').addClass('hidden');
    }, 200);
}

$('#rejectForm').on('submit', function (e) {
    e.preventDefault();
    let form = $(this);
    let docId = $('#reject_document_id').val();
    let data = form.serialize();

    $.post(`/mr/document/${docId}/reject`, data, function (res) {
        if (res.success) {
            showToast('success', res.message);
            $('#doc-table').DataTable().ajax.reload(null, false);
            closeRejectModal();
        } else {
            showToast('error', "Failed: " + res.message);
        }
    }).fail(function (err) {
        console.error(err.responseText);
        showToast('error', 'An error occurred.');
    });
});

function obsoleteDOC(docId, docNumber) {
    $('#obsolete_document_id').val(docId);
    $('#obsoleteModal').removeClass('hidden');
    setTimeout(() => {
        $('#obsoleteModal .modal-content').removeClass('scale-95 opacity-0');
    }, 10);
}

function closeObsolete() {
    $('#obsoleteModal .modal-content').addClass('scale-95 opacity-0');
    setTimeout(() => {
        $('#obsoleteModal').addClass('hidden');
    }, 200);
}

$('#obsoleteForm').on('submit', function (e) {
    e.preventDefault();
    let form = $(this);
    let docId = $('#obsolete_document_id').val();
    console.log('docId:', docId);
    let data = form.serialize();

    $.post(`/mr/document/${docId}/obsolete`, data, function (res) {
        if (res.success) {
            showToast('success', res.message);
            $('#doc-table').DataTable().ajax.reload(null, false);
            closeObsolete();
        } else {
            showToast('error', "Failed: " + res.message);
        }
    }).fail(function (err) {
        console.error(err.responseText);
        showToast('error', 'An error occurred.');
    });
});


function approveDOC(id) {

    Swal.fire({
        title: 'Approve this Document?',
        html: `Make sure you have agreed to all the contents of the document`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, Approve it!',
        cancelButtonText: 'Cancel'
     }).then(result => {
        if (result.isConfirmed) {
            $.post(`/mr/document/${id}/approve`, {
                _token: '{{ csrf_token() }}'
            }, function(res) {
                // ✅ res tersedia di sini
                showToast('success', 'Document has been Approved!');
                 $('#doc-table').DataTable().ajax.reload(null, false);
            }).fail(function() {
                showToast('error', 'Terjadi kesalahan saat menyetujui document.');
            });
        }
    });
}

function reviewDOC(id, docNumber) {

    Swal.fire({
        title: 'Review Document?',
        html: `Review this Document: <strong>${docNumber} </strong>?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, Review it!',
        cancelButtonText: 'Cancel'
     }).then(result => {
        if (result.isConfirmed) {
            $.post(`/mr/document/${id}/review`, {
                _token: '{{ csrf_token() }}'
            }, function(res) {
                // ✅ res tersedia di sini
                showToast('success', 'Document has been Review: ' + res.document_number);
                 $('#doc-table').DataTable().ajax.reload(null, false);
            }).fail(function() {
                showToast('error', 'Terjadi kesalahan saat review document.');
            });
        }
    });
}

function authorizedDOC(id) {

    Swal.fire({
        title: 'Authorize Document',
        html: `Make sure you have agreed to all the contents of the document`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, Authorized it!',
        cancelButtonText: 'Cancel'
     }).then(result => {
        if (result.isConfirmed) {
            $.post(`/mr/document/${id}/authorized`, {
                _token: '{{ csrf_token() }}'
            }, function(res) {
                // ✅ res tersedia di sini
                showToast('success', 'Document has been Authorized and the status is Published');
                 $('#doc-table').DataTable().ajax.reload(null, false);
            }).fail(function() {
                showToast('error', 'Terjadi kesalahan saat mengesahkan Document.');
            });
        }
    });
}
function resubmitDOC(id, docNumber) {
    // Bisa tampilkan nomor dokumen di judul modal
    document.querySelector('#resubmitModal h2').innerText = 
        `Resubmit Document (${docNumber})`;

    // Tampilkan modal
    document.getElementById('resubmitModal').classList.remove('hidden');
}

function closeResubmitModal() {
    document.getElementById('resubmitModal').classList.add('hidden');
}
 // Animasi ketika modal dibuka
  function openModal() {
    document.getElementById('socializeModal').classList.remove('hidden');
    setTimeout(() => {
      document.getElementById('modalContent').classList.remove('scale-95', 'opacity-0');
      document.getElementById('modalContent').classList.add('scale-100', 'opacity-100');
    }, 10);
  }

  // Animasi ketika modal ditutup
  function closeModal() {
    const modalContent = document.getElementById('modalContent');
    modalContent.classList.add('scale-95', 'opacity-0');
    modalContent.classList.remove('scale-100', 'opacity-100');
    setTimeout(() => {
      document.getElementById('socializeModal').classList.add('hidden');
    }, 200);
  }

// Open modal dan ambil data dari backend
function updateDOC(documentId) {
    $('#document_id').val(documentId);
    $('#docCopiesContainer').html('<div class="text-center text-gray-500">Loading...</div>');

    $.get('/mr/document/copies/' + documentId, function (data) {
        if (!data || data.length === 0) {
            $('#docCopiesContainer').html('<p class="text-gray-500">No department copies found.</p>');
            return;
        }

      let html = '';
data.forEach(item => {
    html += `
    <div class="p-4 bg-white rounded-xl bg-blue-50 shadow-sm mb-3 border border-blue-100">
        <div class="flex justify-between items-center mb-2">
            <span class="font-semibold text-gray-800">${item.department_name}</span>
            <span class="text-sm text-gray-500 underline">${item.qty} Salinan</span>
        </div>

        <!-- Input tanggal -->
        <input type="date" name="dates[${item.id}]" value="${item.date ? item.date : ''}" 
               class="w-full px-3 py-2 mb-3 text-sm border border-blue-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400" />

        <!-- Input file bukti -->
        <input type="file" name="photos[${item.id}]" accept="image/*"
               class="w-full px-3 py-2 mb-1 text-sm border border-blue-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-400">
        <p class="text-xs text-gray-400 italic">Wajib unggah bukti sosialisasi.</p>
    </div>
    `;
});


        $('#docCopiesContainer').html(html);
        openModal(); // gunakan animasi modal yang sebelumnya kita buat
    }).fail(() => {
        $('#docCopiesContainer').html('<p class="text-red-500">Failed to load data.</p>');
    });
}

// Close modal
function closeModal() {
    const modalContent = $('#modalContent');
    modalContent.removeClass('scale-100 opacity-100').addClass('scale-95 opacity-0');
    setTimeout(() => {
        $('#socializeModal').addClass('hidden');
    }, 200);
}
$('#socializeForm').on('submit', function (e) {
    e.preventDefault();

    // Gunakan FormData agar file bisa dikirim
    const formData = new FormData(this);

    $.ajax({
        url: '/mr/document/save-socialize',
        type: 'POST',
        data: formData,
        processData: false,  // penting agar jQuery tidak mengubah data
        contentType: false,  // penting agar header multipart/form-data otomatis
        success: function(res) {
            if (res.success) {
                showToast('success', 'Socialization dates saved successfully!');
                closeModal();
                $('#doc-table').DataTable().ajax.reload(null, false);
            } else {
                showToast('error', res.message || 'Failed to save socialize dates.');
            }
        },
        error: function() {
            showToast('error', 'Server error while saving dates.');
        }
    });
});


let currentDocId = null;

// buka modal
function resubmitDOC(id, docNumber) {
    currentDocId = id;
    $("#resubmitTitle").text(`Resubmit Document (${docNumber})`);
    $("#resubmitModal").removeClass("hidden");
}

// tutup modal
$("#cancelResubmit").on("click", function () {
    $("#resubmitModal").addClass("hidden");
    $("#resubmitForm")[0].reset();
});

// submit form via AJAX
$("#resubmitForm").on("submit", function (e) {
    e.preventDefault();

    let formData = new FormData(this);

     $.ajax({
        url: `/mr/document/${currentDocId}/resubmit`,
        type: "POST",
        data: formData,
        processData: false,
        contentType: false,
        success: function (res) {
            if (res.success) {
                $("#resubmitModal").addClass("hidden");
                showToast('success', 'Document has been Resubmit: ' + res.document_number);
                 $('#doc-table').DataTable().ajax.reload(null, false); // reload datatable tanpa reset page
            } else {
                 showToast('error', res.message || 'Failed to save socialize dates.');
            }
        }
    });
});

 function confirmDelete(id, docNumber) {
    Swal.fire({
         title: "Are you sure you want to delete " + docNumber +"?",
        text: "This action cannot be undone!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Yes, delete!',
        cancelButtonText: 'Cancel'
    }).then((result) => {
        if (result.isConfirmed) {
            $.ajax({
                url: `/mr/document/${id}/destroy`,
                type: 'DELETE',
                data: {
                    _token: $('meta[name="csrf-token"]').attr('content')
                },
                success: function (res) {
                    Swal.fire('Deleted!', res.doc_number, 'success');
                    $('#doc-table').DataTable().ajax.reload(null, false);
                },
                error: function () {
                    Swal.fire('Gagal!', 'Delete Document Failed.', 'error');
                }
            });
        }
    });
}

let selectedReturnId = null;

// buka modal
function openReturnModal(id) {
    selectedReturnId = id;
    $('#returnNote').val('');
    $('#returnModal').removeClass('hidden').addClass('flex');
}

// cancel
$('#cancelReturn').on('click', function () {
    $('#returnModal').addClass('hidden').removeClass('flex');
});

// submit
$('#submitReturn').on('click', function () {

    const note = $('#returnNote').val().trim();

    if (!note) {
        showToast('error', 'Catatan wajib diisi!');
        return;
    }

    // optional: auto bullet format
    const formattedNote = note
        .split('\n')
        .map(line => line.trim() ? '• ' + line.trim() : '')
        .join('\n');

    $.ajax({
        url: `/mr/document/return/${selectedReturnId}`,
        method: 'POST',
        data: {
            note: formattedNote,
            _token: '{{ csrf_token() }}'
        },
        success: function (res) {
            showToast('success', 'Document berhasil di-return');

            $('#returnModal').addClass('hidden').removeClass('flex');

            setTimeout(() => {
                location.reload();
            }, 1000);
        },
        error: function () {
            showToast('error', 'Gagal melakukan return');
        }
    });
});

$('#returnNote').on('keydown', function(e) {
    if (e.key === 'Enter') {
        e.preventDefault();
        const cursorPos = this.selectionStart;
        const value = $(this).val();

        const newText = value.substring(0, cursorPos) + '\n• ' + value.substring(cursorPos);
        $(this).val(newText);

        this.selectionStart = this.selectionEnd = cursorPos + 3;
    }
});

$(function(){

    // ── Confirm Receipt (tanpa file, hanya konfirmasi) ──
    $(document).on('submit', '.confirm-received-form', function(e){
        e.preventDefault();
        var $form = $(this);
        var $btn  = $form.find('button[type="submit"]');
        $btn.prop('disabled', true).text('Processing...');

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            success: function(response){
                if(response.success){
                    showToast('success', response.message);
                    setTimeout(function() { location.reload(); }, 1500);
                } else {
                    showToast('error', response.message || 'Error');
                    $btn.prop('disabled', false).text('Confirm Receipt');
                }
            },
            error: function(xhr){
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Server error';
                showToast('error', msg);
                $btn.prop('disabled', false).text('Confirm Receipt');
            }
        });
    });

    // ── Confirm Socialization (wajib evidence) ──
    $(document).on('submit', '.confirm-socialize-form', function(e){
        e.preventDefault();
        var $form = $(this);
        var formData = new FormData(this);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
            },
            success: function(response){
                if(response.success){
                    showToast('success', response.message);
                    setTimeout(function() { location.reload(); }, 1500);
                } else {
                    showToast('error', response.message || 'Error');
                }
            },
            error: function(xhr){
                var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Server error';
                showToast('error', msg);
            }
        });
    });

    // ── Confirm Taken (wajib evidence) ──
$(document).on('submit', '.confirm-taken-form', function(e){
    e.preventDefault();
    var $form = $(this);
    var formData = new FormData(this);

    $.ajax({
        url: $form.attr('action'),
        method: 'POST',
        data: formData,
        processData: false,
        contentType: false,
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        },
        success: function(response){
            if(response.success){
                showToast('success', response.message);
                setTimeout(function() { location.reload(); }, 1500);
            } else {
                showToast('error', response.message || 'Error');
            }
        },
        error: function(xhr){
            var msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Server error';
            showToast('error', msg);
        }
    });
});

});

feather.replace(); // ⬅️ Ini untuk memastikan ikon feather muncul ulang setiap render
  </script>

@endpush


@endsection