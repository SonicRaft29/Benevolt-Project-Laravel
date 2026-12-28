param([int]$Cible = 0)
$ErrorActionPreference = 'Stop'
# Seul le fichier local ouvert directement est eligible, jamais le PBIX autonome.
$rapport = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '.local\Benevolt_Local.pbix')).Path
$instances = Get-CimInstance Win32_Process -Filter "Name='PBIDesktop.exe'"
foreach ($instance in $instances) {
    if (!$instance.CommandLine -or $instance.CommandLine.IndexOf('"' + $rapport + '"', [StringComparison]::OrdinalIgnoreCase) -lt 0) { continue }
    $app = Get-Process -Id $instance.ProcessId
    if ($app.MainWindowTitle -notmatch '^Benevolt_Local( - Power BI Desktop)?$') { continue }
    if (!$Cible) { Write-Output $app.Id; exit 0 }
    if ($app.Id -ne $Cible) { continue }

    Add-Type -AssemblyName UIAutomationClient,UIAutomationTypes
    $fenetre = [Windows.Automation.AutomationElement]::FromHandle($app.MainWindowHandle)
    $bouton = [Windows.Automation.PropertyCondition]::new(
        [Windows.Automation.AutomationElement]::ControlTypeProperty, [Windows.Automation.ControlType]::Button)
    foreach ($element in $fenetre.FindAll([Windows.Automation.TreeScope]::Descendants, $bouton)) {
        if ($element.Current.Name -notin @('Actualiser','Refresh') -or !$element.Current.IsEnabled) { continue }
        $parent = [Windows.Automation.TreeWalker]::ControlViewWalker.GetParent($element)
        if ($parent.Current.Name -ne $element.Current.Name) { continue }
        $action = $null
        if ($element.TryGetCurrentPattern([Windows.Automation.InvokePattern]::Pattern, [ref]$action)) {
            $action.Invoke()
            Write-Output 'OK'
            exit 0
        }
    }
    throw 'Bouton Actualiser inaccessible. Afficher le ruban Accueil.'
}
