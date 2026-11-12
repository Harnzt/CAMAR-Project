// ====================================
// 1. INITIALIZE ON LOAD
// ====================================
document.addEventListener('DOMContentLoaded', function() {
    loadEmissionData();
    initializeServerSort();
});

// ====================================
// 2. LOAD EMISSION DATA FROM CALCULATOR
// ====================================
function loadEmissionData() {
    const savedInputs = localStorage.getItem('calculatorInputs');
    
    if (savedInputs) {
        const inputs = JSON.parse(savedInputs);
        
        const fuelConsumption = parseFloat(inputs['fuel-consumption']) || 0;
        const fuelFactor = parseFloat(inputs['fuel-factor']) || 2.68;
        const electricityConsumption = parseFloat(inputs['electricity-consumption']) || 0;
        const electricityFactor = parseFloat(inputs['electricity-factor']) || 0.85;
        const transportDistance = parseFloat(inputs['transport-distance']) || 0;
        const transportFactor = parseFloat(inputs['transport-factor']) || 0.21;
        const wasteAmount = parseFloat(inputs['waste-amount']) || 0;
        const wasteFactor = parseFloat(inputs['waste-factor']) || 0.5;
        
        const scope1 = fuelConsumption * fuelFactor;
        const scope2 = electricityConsumption * electricityFactor;
        const scope3 = (transportDistance * transportFactor) + (wasteAmount * wasteFactor);
        const total = scope1 + scope2 + scope3;
        
        const treeEquivalent = Math.ceil(total / 21.77);
        const offsetNeeded = (total / 1000).toFixed(2);
        
        const totalEmissionsEl = document.getElementById('total-emissions');
        const treeEquivalentEl = document.getElementById('tree-equivalent');
        const offsetNeededEl = document.getElementById('offset-needed');

        if (totalEmissionsEl) totalEmissionsEl.textContent = total.toFixed(2);
        if (treeEquivalentEl) treeEquivalentEl.textContent = treeEquivalent.toLocaleString('id-ID');
        if (offsetNeededEl) offsetNeededEl.textContent = offsetNeeded;
    }

    if (typeof userEmission !== 'undefined' && userEmission.total_kg > 0) {
        const totalEmissionsEl = document.getElementById('total-emissions');
        const treeEquivalentEl = document.getElementById('tree-equivalent');
        const offsetNeededEl = document.getElementById('offset-needed');

        if (totalEmissionsEl) totalEmissionsEl.textContent = userEmission.total_kg.toLocaleString('id-ID');
        if (treeEquivalentEl) treeEquivalentEl.textContent = Math.round(userEmission.tree_equivalent).toLocaleString('id-ID');
        if (offsetNeededEl) offsetNeededEl.textContent = (userEmission.total_kg / 1000).toFixed(2);
    }
}

// ====================================
// 3. SERVER-SIDE SORT FORM
// ====================================
function initializeServerSort() {
    const sortSelect = document.getElementById('sort-select');

    if (sortSelect && sortSelect.form) {
        sortSelect.addEventListener('change', function() {
            sortSelect.form.submit();
        });
    }
}
