/**
 * @author  Volkan Cekmez Moll
 * @version 1.0
 * @since   2025-03-19
 * @package StopSales2.0
 */

document.addEventListener("DOMContentLoaded", function () {
    console.log("Scripts cargados correctamente");

    function confirmarProceso(event) {
        event.preventDefault();
        let url = event.target.href;
        if (confirm("¿Estás seguro de que quieres procesar esta tarea?")) {
            window.location.href = url;
        }
    }

    let procesarLinks = document.querySelectorAll("a[href^='/procesar/']");
    procesarLinks.forEach(link => {
        link.addEventListener("click", confirmarProceso);
    });
});

/*---------------------Modal-documentación---------------------*/

document.getElementById("openDoc").addEventListener("click", function(e) {
    e.preventDefault();
    document.getElementById("docModal").style.display = "block";
});
document.getElementById("closeDoc").addEventListener("click", function() {
    document.getElementById("docModal").style.display = "none";
});
window.onclick = function(event) {
    const modal = document.getElementById("docModal");
    if (event.target == modal) {
        modal.style.display = "none";
    }
}

/*---------------------Orders-Table---------------------*/
function sortTable(n) {
    const table = document.getElementById("logsTable");
    let rows, switching, i, x, y, shouldSwitch, dir, switchcount = 0;
    switching = true;
    dir = "asc";
    
    while (switching) {
        switching = false;
        rows = table.rows;
        
        for (i = 1; i < (rows.length - 1); i++) {
            shouldSwitch = false;
            
            x = rows[i].getElementsByTagName("TD")[n];
            y = rows[i + 1].getElementsByTagName("TD")[n];
            
            const xContent = x.textContent || x.innerText;
            const yContent = y.textContent || y.innerText;

            if (dir === "asc") {
                if (xContent.toLowerCase() > yContent.toLowerCase()) {
                    shouldSwitch = true;
                    break;
                }
            } else if (dir === "desc") {
                if (xContent.toLowerCase() < yContent.toLowerCase()) {
                    shouldSwitch = true;
                    break;
                }
            }
        }
        
        if (shouldSwitch) {
            rows[i].parentNode.insertBefore(rows[i + 1], rows[i]);
            switching = true;
            switchcount++;
        } else {
            if (switchcount === 0 && dir === "asc") {
                dir = "desc";
                switching = true;
            }
        }
    }
}