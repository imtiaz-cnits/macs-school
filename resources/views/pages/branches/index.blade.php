@extends('tyro-dashboard::layouts.admin')

@section('title', 'Branch Management')

@push('meta')
<meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@push('styles')
<style>
    .modal-active { display: flex !important; animation: fadeIn 0.2s ease-in-out; }
    @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
</style>
@endpush

@section('content')
@php
    $suggestedNextRange = app(\App\Services\StudentIdGeneratorService::class)->suggestNextBranchRange();
@endphp
<div class="w-full min-h-screen">
    
    <!-- Header Section -->
    <div class="mb-8 flex flex-col md:flex-row justify-between items-center gap-4 no-print">
        <div>
            <h1 class="text-3xl font-black text-gray-900 dark:text-white tracking-tight flex items-center gap-3">
                <svg class="w-8 h-8 text-themeBlue" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                </svg>
                Branch Management
            </h1>
            <p class="text-sm font-medium text-gray-555 dark:text-gray-400 mt-1">Manage institutional campuses, branches, and regional school centers</p>
        </div>
        <button onclick="window.openModal('createModal')" class="h-11 px-6 bg-gradient-to-r from-themeBlue to-themeGreen text-white text-xs font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all uppercase tracking-widest flex items-center justify-center gap-2 whitespace-nowrap active:scale-95">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
            Add New Branch
        </button>
    </div>

    <!-- Data Table Card -->
    <div class="bg-white dark:bg-themeNavy border border-gray-100 dark:border-white/[0.06] rounded-3xl p-6 shadow-sm hover:shadow-md transition-all duration-300">
        <div class="table-container bg-transparent !border-none !shadow-none !mt-2 !mb-0 overflow-x-auto">
            <table class="w-full text-left border-collapse table">
                <thead>
                    <tr class="!bg-transparent">
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-550 uppercase tracking-[0.2em] text-center w-20">SL</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em]">Branch Name</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em]">ID Serial Range</th>
                        <th class="!bg-transparent border-b border-gray-200 dark:border-white/[0.08] !py-3 !px-4 text-[10px] font-black text-gray-400 dark:text-gray-555 uppercase tracking-[0.2em] text-right w-48">Actions</th>
                    </tr>
                </thead>
                <tbody id="tableList">
                    <tr class="animate-pulse">
                        <td class="py-4 px-4 text-center"><div class="h-4 w-8 mx-auto bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                        <td class="py-4 px-4"><div class="h-4 w-44 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                        <td class="py-4 px-4"><div class="h-4 w-32 bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                        <td class="py-4 px-4"><div class="h-4 w-20 ml-auto bg-gray-200 dark:bg-gray-700/60 rounded-md"></div></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create Modal -->
<div id="createModal" class="hidden fixed inset-0 z-[9999] items-center justify-center bg-themeDark/40 backdrop-blur-md p-4">
    <div class="bg-white dark:bg-themeNavy w-full max-w-md rounded-3xl shadow-xl overflow-hidden border border-gray-100 dark:border-white/[0.08]">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.05] flex justify-between items-center">
            <h3 class="text-sm font-black text-gray-800 dark:text-white uppercase tracking-wider">Add New Branch</h3>
            <button onclick="window.closeModal('createModal')" class="text-gray-400 hover:text-red-500 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Branch Name <span class="text-red-500 ml-0.5">*</span></label>
                <input type="text" id="BranchName" class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-semibold text-gray-700 dark:text-gray-200 px-3 placeholder-gray-400" placeholder="e.g. Main Branch">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">ID Range Start</label>
                    <input type="number" id="BranchIdStart" min="1" max="99999" class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-mono font-semibold text-gray-700 dark:text-gray-200 px-3 placeholder-gray-400" placeholder="e.g. 10001">
                </div>
                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">ID Range End</label>
                    <input type="number" id="BranchIdEnd" min="1" max="99999" class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-mono font-semibold text-gray-700 dark:text-gray-200 px-3 placeholder-gray-400" placeholder="e.g. 14999">
                </div>
            </div>
            <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">Auto-suggested non-overlapping 5-digit Student ID serial block (1–99999).</p>
        </div>
        <div class="px-6 py-4 bg-gray-50 dark:bg-themeDark/50 flex justify-end gap-3 border-t border-gray-100 dark:border-white/[0.05]">
            <button onclick="window.closeModal('createModal')" class="h-11 px-6 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-750 text-gray-655 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-wider transition-all">Cancel</button>
            <button onclick="window.SaveData()" class="h-11 px-8 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest flex items-center justify-center">Save Branch</button>
        </div>
    </div>
</div>

<!-- Update Modal -->
<div id="updateModal" class="hidden fixed inset-0 z-[9999] items-center justify-center bg-themeDark/40 backdrop-blur-md p-4">
    <div class="bg-white dark:bg-themeNavy w-full max-w-md rounded-3xl shadow-xl overflow-hidden border border-gray-100 dark:border-white/[0.08]">
        <div class="px-6 py-4 border-b border-gray-100 dark:border-white/[0.05] flex justify-between items-center">
            <h3 class="text-sm font-black text-gray-800 dark:text-white uppercase tracking-wider">Update Branch</h3>
            <button onclick="window.closeModal('updateModal')" class="text-gray-400 hover:text-red-500 transition-colors">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
        </div>
        <div class="p-6 space-y-4">
            <input type="hidden" id="updateID">
            <div>
                <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">Branch Name <span class="text-red-500 ml-0.5">*</span></label>
                <input type="text" id="BranchNameUpdate" class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-semibold text-gray-700 dark:text-gray-200 px-3">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">ID Range Start</label>
                    <input type="number" id="BranchIdStartUpdate" min="1" max="99999" class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-mono font-semibold text-gray-700 dark:text-gray-200 px-3" placeholder="Optional">
                </div>
                <div>
                    <label class="text-[10px] font-black tracking-widest text-gray-555 dark:text-gray-400 uppercase mb-2 block">ID Range End</label>
                    <input type="number" id="BranchIdEndUpdate" min="1" max="99999" class="w-full h-11 border-2 border-gray-100 dark:border-gray-800 rounded-xl bg-gray-50/50 dark:bg-themeDark focus:outline-none focus:ring-4 focus:ring-themeBlue/10 focus:border-themeBlue transition-all text-sm font-mono font-semibold text-gray-700 dark:text-gray-200 px-3" placeholder="Optional">
                </div>
            </div>
            <p class="text-[11px] font-medium text-gray-500 dark:text-gray-400">Non-overlapping 5-digit Student ID serial block (1–99999).</p>
        </div>
        <div class="px-6 py-4 bg-gray-50 dark:bg-themeDark/50 flex justify-end gap-3 border-t border-gray-100 dark:border-white/[0.05]">
            <button onclick="window.closeModal('updateModal')" class="h-11 px-6 bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-750 text-gray-655 dark:text-gray-300 text-xs font-black rounded-xl uppercase tracking-wider transition-all">Cancel</button>
            <button onclick="window.UpdateData()" class="h-11 px-8 bg-gradient-to-r from-themeBlue to-themeGreen text-white font-black rounded-xl shadow-md hover:shadow-lg hover:-translate-y-0.5 transition-all text-xs uppercase tracking-widest flex items-center justify-center">Update Changes</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
<script>
    window.suggestedNextRange = @json($suggestedNextRange);

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatSerialRange(start, end) {
        if (start === null || start === undefined || start === '' || end === null || end === undefined || end === '') {
            return '<span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-gray-100 dark:bg-themeDark text-gray-500 dark:text-gray-400 text-[11px] font-bold">Unconfigured</span>';
        }
        const s = String(start).padStart(5, '0');
        const e = String(end).padStart(5, '0');
        return `<span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-blue-300 font-mono font-black text-xs">${s} &ndash; ${e}</span>`;
    }

    function extractApiError(error, fallback) {
        const errors = error?.response?.data?.errors;
        if (errors && typeof errors === 'object') {
            const firstKey = Object.keys(errors)[0];
            if (firstKey && Array.isArray(errors[firstKey]) && errors[firstKey][0]) {
                return errors[firstKey][0];
            }
        }
        return error?.response?.data?.message || fallback;
    }

    window.openModal = function(id) {
        document.getElementById(id).classList.remove('hidden');
        document.getElementById(id).classList.add('modal-active');
        if (id === 'createModal') {
            document.getElementById('BranchName').value = '';
            document.getElementById('BranchIdStart').value = window.suggestedNextRange?.start ?? '';
            document.getElementById('BranchIdEnd').value = window.suggestedNextRange?.end ?? '';
        }
    };

    window.closeModal = function(id) {
        document.getElementById(id).classList.remove('modal-active');
        document.getElementById(id).classList.add('hidden');
    };

    function getAuthHeaders() {
        return { 
            headers: { 
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            } 
        };
    }

    window.fetchList = async function() {
        let list = document.getElementById('tableList');
        try {
            let res = await axios.get("/ajax/branches", getAuthHeaders());
            list.innerHTML = ''; 
            let data = res.data.branchData || res.data.data || res.data;
            if (res.data.suggestedNextRange) {
                window.suggestedNextRange = res.data.suggestedNextRange;
            }

            if (!data || data.length === 0) {
                list.innerHTML = `<tr><td colspan="4" class="py-12 text-center text-gray-500 font-bold uppercase tracking-wider">No branches found. Add a new branch.</td></tr>`;
                return;
            }

            data.forEach((item, index) => {
                let row = `
                    <tr class="hover:bg-gray-50/60 dark:hover:bg-themeNavy/25 transition-colors border-b border-gray-100 dark:border-white/[0.04]">
                        <td class="py-4 px-4 text-center font-mono font-black text-gray-555 dark:text-gray-400 text-sm">${index + 1}</td>
                        <td class="py-4 px-4 text-sm font-bold text-gray-900 dark:text-gray-100">${escapeHtml(item.branch_name)}</td>
                        <td class="py-4 px-4">${formatSerialRange(item.student_id_start, item.student_id_end)}</td>
                        <td class="py-4 px-4">
                            <div class="flex items-center justify-end gap-2.5">
                                <!-- Edit Button -->
                                <button onclick="window.FillUpdateForm(${item.id})" class="action-btn text-themeBlue hover:text-themeBlue hover:border-themeBlue" title="Edit Branch">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>
                                <!-- Delete Button -->
                                <button onclick="window.DeleteID(${item.id})" class="action-btn text-red-650 hover:text-red-800 hover:border-red-600" title="Delete Branch">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>
                        </td>
                    </tr>`;
                list.innerHTML += row;
            });
        } catch (e) { list.innerHTML = `<tr><td colspan="4" class="py-12 text-center text-red-500">Error loading data.</td></tr>`; }
    };

    window.SaveData = async function() {
        let name = document.getElementById('BranchName').value.trim();
        let start = document.getElementById('BranchIdStart').value.trim();
        let end = document.getElementById('BranchIdEnd').value.trim();
        if (!name) return showAlert("Branch Name is required!", "Field Required");
        try {
            let res = await axios.post("/ajax/branches", {
                branch_name: name,
                student_id_start: start === '' ? null : parseInt(start, 10),
                student_id_end: end === '' ? null : parseInt(end, 10),
            }, getAuthHeaders());
            if (res.status === 200 || res.status === 201) {
                window.closeModal('createModal');
                window.fetchList();
            }
        } catch (e) { showAlert(extractApiError(e, "Failed to save the branch."), "Save Failed"); }
    };

    window.FillUpdateForm = async function(id) {
        try {
            let res = await axios.get("/ajax/branches/" + id, getAuthHeaders());
            let data = res.data.data || res.data.rows;
            document.getElementById('updateID').value = id;
            document.getElementById('BranchNameUpdate').value = data.branch_name || '';
            document.getElementById('BranchIdStartUpdate').value = data.student_id_start ?? '';
            document.getElementById('BranchIdEndUpdate').value = data.student_id_end ?? '';
            window.openModal('updateModal');
        } catch (e) { showAlert("Failed to fetch branch data.", "Error"); }
    };

    window.UpdateData = async function() {
        let id = document.getElementById('updateID').value;
        let name = document.getElementById('BranchNameUpdate').value.trim();
        let start = document.getElementById('BranchIdStartUpdate').value.trim();
        let end = document.getElementById('BranchIdEndUpdate').value.trim();
        if (!name) return showAlert("Branch Name is required!", "Field Required");
        try {
            let res = await axios.put("/ajax/branches/" + id, {
                branch_name: name,
                student_id_start: start === '' ? null : parseInt(start, 10),
                student_id_end: end === '' ? null : parseInt(end, 10),
            }, getAuthHeaders());
            if (res.status === 200) {
                window.closeModal('updateModal');
                window.fetchList();
            }
        } catch (e) { showAlert(extractApiError(e, "Failed to update branch details."), "Update Failed"); }
    };

    window.DeleteID = async function(id) {
        if (await showDanger('Delete Branch', 'Are you sure you want to delete this branch? This action cannot be undone.')) {
            try {
                let res = await axios.delete("/ajax/branches/" + id, getAuthHeaders());
                if(res.status === 200) { 
                    window.fetchList(); 
                    showSuccess("Branch deleted successfully.");
                }
            } catch (e) { 
                showAlert("Delete Failed!", "Error"); 
            }
        }
    };

    document.addEventListener('DOMContentLoaded', () => { window.fetchList(); });
</script>
@endpush