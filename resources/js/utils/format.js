export function formatRupee(amount) {
    const num = Number(amount || 0);
    return '₹' + num.toLocaleString('en-IN', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    });
}

export function formatRupeeDecimals(amount) {
    const num = Number(amount || 0);
    return '₹' + num.toLocaleString('en-IN', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}
